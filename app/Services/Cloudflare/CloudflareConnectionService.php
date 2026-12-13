<?php

namespace App\Services\Cloudflare;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Services\Domains\DomainService;
use Illuminate\Support\Str;

class CloudflareConnectionService
{
    public function __construct(private DnsProviderFactory $factory, private AuditLogger $audit) {}

    public function verify(CloudflareConnection $connection): bool
    {
        if (config('services.cloudflare.driver') === 'fake') {
            $connection->update(['status' => 'active', 'last_verified_at' => now(), 'last_error' => null]);

            return true;
        }
        try {
            $result = $this->factory->client($connection)->verifyToken();
            $ok = ($result['status'] ?? null) === 'active';
            $connection->update([
                'status' => $ok ? 'active' : 'invalid',
                'last_verified_at' => now(),
                'last_error' => $ok ? null : 'Token is not active.',
            ]);

            return $ok;
        } catch (ProviderException $e) {
            $connection->update(['status' => 'invalid', 'last_verified_at' => now(), 'last_error' => $e->safeMessage]);

            return false;
        }
    }

    /** Discover zones visible to the token and upsert them locally. Returns the number of zones synced. */
    public function syncZones(CloudflareConnection $connection): int
    {
        if (config('services.cloudflare.driver') === 'fake') {
            // In fake mode zones are created manually by the admin; mark them active.
            $connection->zones()->update(['status' => 'active', 'last_synced_at' => now()]);
            $connection->update(['status' => 'active', 'last_error' => null]);

            return $connection->zones()->count();
        }

        $zones = $this->factory->client($connection)->forAllAccounts()->listZones();
        // Listing worked, so the token is good: (re)activate the connection.
        if ($connection->status !== 'active' || $connection->last_error) {
            $connection->update(['status' => 'active', 'last_error' => null, 'last_verified_at' => now()]);
        }
        // Remember the account id (needed for the mail Worker) the first time we see it.
        $accountId = collect($zones)->pluck('account.id')->filter()->first();
        if ($accountId && ! $connection->account_id) {
            $connection->update(['account_id' => $accountId]);
        }
        foreach ($zones as $z) {
            $real = CloudflareZone::updateOrCreate(
                ['zone_id' => $z['id']],
                [
                    'cloudflare_connection_id' => $connection->id,
                    'name' => strtolower($z['name']),
                    'status' => $z['status'] ?? 'pending',
                    'name_servers' => $z['name_servers'] ?? [],
                    'original_name_servers' => $z['original_name_servers'] ?? [],
                    'last_synced_at' => now(),
                ]
            );
            $this->replaceTestZones($real);
        }
        $this->audit->log('cloudflare.zones_synced', $connection, ['count' => count($zones)]);

        return count($zones);
    }

    /**
     * Zones made in test mode ("local-…", with simulated nameservers) are replaced by the real zone of
     * the same name: domains are re-linked and their mail setup runs again against the real zone.
     */
    public function replaceTestZones(CloudflareZone $real): void
    {
        if (str_starts_with($real->zone_id, 'local-')) {
            return;
        }
        foreach (CloudflareZone::where('name', $real->name)->where('zone_id', 'like', 'local-%')->get() as $test) {
            foreach (Domain::withTrashed()->where('cloudflare_zone_id', $test->id)->get() as $domain) {
                $domain->forceFill(['cloudflare_zone_id' => $real->id])->save();
                if ($real->status === 'active' && $domain->status === 'pending' && ! $domain->trashed()) {
                    $domain->forceFill(['status' => 'active'])->save();
                }
                if (! $domain->trashed() && $domain->capabilities?->mail_enabled) {
                    \App\Services\Mail\BuiltInMail::enableForDomain($domain->refresh());
                }
                $this->audit->log('cloudflare.test_zone_replaced', $domain, ['zone' => $real->name]);
            }
            $test->delete();
        }
    }

    /** Fake-mode helper so local environments can register a zone without the API. */
    public function addLocalZone(CloudflareConnection $connection, string $name): CloudflareZone
    {
        return CloudflareZone::firstOrCreate(
            ['name' => strtolower($name), 'cloudflare_connection_id' => $connection->id],
            ['zone_id' => 'local-'.Str::lower(Str::random(24)), 'status' => 'active', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], 'last_synced_at' => now()]
        );
    }

    /**
     * One-click connect: save the token, verify it, discover every zone and list each one as a
     * domain in the admin inventory. Returns [connection, ok, zones, imported].
     */
    public function connect(string $token, ?string $name, User $actor): array
    {
        $connection = CloudflareConnection::create([
            'name' => $name ?: 'Cloudflare',
            'api_token' => $token,
            'type' => 'platform',
            'auth_type' => 'api_token',
        ]);
        $this->audit->log('cloudflare.connection_created', $connection, ['name' => $connection->name], $actor);
        if (! $this->verify($connection)) {
            return [$connection, false, 0, 0];
        }
        [$zones, $imported] = $this->syncAndImport($connection, $actor);

        return [$connection, true, $zones, $imported];
    }

    /** Refresh zones from Cloudflare and make sure every zone is listed as a domain. */
    public function syncAndImport(CloudflareConnection $connection, ?User $actor = null): array
    {
        $zones = $this->syncZones($connection);

        return [$zones, $this->importDomains($connection, $actor)];
    }

    /**
     * Lists every zone of the connection as a platform domain. Existing domains with the same name are
     * linked to their zone; nothing is ever deleted. Services (Domain / Mail) stay OFF until the admin
     * switches them on. Returns the number of newly listed domains.
     */
    public function importDomains(CloudflareConnection $connection, ?User $actor = null): int
    {
        $actor ??= User::where('role', 'super_admin')->orderBy('id')->first();
        $domains = app(DomainService::class);
        $imported = 0;
        foreach ($connection->zones()->orderBy('name')->get() as $zone) {
            $existing = Domain::withTrashed()->where('name', $zone->name)->first();
            if ($existing) {
                if (! $existing->trashed() && ! $existing->cloudflare_zone_id) {
                    $domains->updateSettings($existing, ['cloudflare_zone_id' => $zone->id], $actor);
                }

                continue;
            }
            try {
                $domains->createPlatformDomain([
                    'name' => $zone->name,
                    'cloudflare_zone_id' => $zone->id,
                    'status' => $zone->isActive() ? 'active' : 'pending',
                ], $actor);
                $imported++;
            } catch (ServiceException) {
                // e.g. a sub-zone of a domain that is already listed: skip it.
            }
        }
        if ($imported) {
            $this->audit->log('cloudflare.domains_imported', $connection, ['count' => $imported], $actor);
        }

        return $imported;
    }
}
