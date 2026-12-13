<?php

namespace App\Services\Cloudflare;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Services\Mail\MailboxService;
use App\Services\Subdomains\SubdomainService;
use Illuminate\Support\Facades\DB;

/**
 * Adds and removes domains directly in Cloudflare from the admin panel, and removes connections.
 * Removing anything always needs an explicit typed confirmation in the UI and is audit-logged;
 * customers' domains and email accounts on a removed domain are suspended (never erased).
 */
class CloudflareDomainManager
{
    public function __construct(
        private DnsProviderFactory $factory,
        private CloudflareConnectionService $connections,
        private AuditLogger $audit,
    ) {}

    /**
     * Makes sure the domain exists as a zone in this Cloudflare account (creates it if needed) and
     * returns the local zone, with the nameservers Cloudflare assigned.
     */
    public function ensureZone(CloudflareConnection $connection, string $name, ?User $actor = null): CloudflareZone
    {
        $local = CloudflareZone::where('name', $name)->first();
        // In real mode a zone left over from test mode ("local-…") is replaced by the real one.
        if ($local && ! (CloudflareSettings::isReal() && str_starts_with($local->zone_id, 'local-'))) {
            return $local;
        }
        if (config('services.cloudflare.driver') === 'fake') {
            $zone = $this->connections->addLocalZone($connection, $name);
            $this->audit->log('cloudflare.zone_created', $connection, ['zone' => $name, 'fake' => true], $actor);

            return $zone;
        }

        $client = $this->factory->client($connection);
        if (! $connection->account_id) {
            $accountId = $client->firstAccountId();
            if (! $accountId) {
                throw new ProviderException('cloudflare', 'Could not find your Cloudflare account. Give the API token access to the account (Account Resources → your account).', false);
            }
            $connection->update(['account_id' => $accountId]);
            $client = $this->factory->client($connection->refresh());
        }

        $remote = $client->findZoneByName($name);
        $created = false;
        if (! $remote) {
            $remote = $client->createZone($connection->account_id, $name);
            $created = true;
        }
        $zone = CloudflareZone::updateOrCreate(['zone_id' => $remote['id']], [
            'cloudflare_connection_id' => $connection->id,
            'name' => strtolower($remote['name'] ?? $name),
            'status' => $remote['status'] ?? 'pending',
            'name_servers' => $remote['name_servers'] ?? [],
            'original_name_servers' => $remote['original_name_servers'] ?? [],
            'last_synced_at' => now(),
        ]);
        $this->audit->log($created ? 'cloudflare.zone_created' : 'cloudflare.zone_linked', $zone, ['zone' => $zone->name, 'name_servers' => $zone->name_servers], $actor);
        $this->connections->replaceTestZones($zone);

        return $zone;
    }

    /** What removing this domain would affect (shown before the admin confirms). */
    public function impact(Domain $domain): array
    {
        return [
            'subdomains' => $domain->subdomains()->whereNotIn('status', ['deleted', 'suspended'])->count(),
            'mailboxes' => $domain->mailDomain ? $domain->mailDomain->mailboxes()->whereNotIn('status', ['deleted', 'suspended'])->count() : 0,
        ];
    }

    /**
     * Removes a domain from the platform after a typed confirmation. Customers' domains and email
     * accounts on it are suspended (kept, never erased). With $deleteZone the Cloudflare zone is
     * deleted too, which removes all its DNS records at Cloudflare.
     */
    public function deleteDomain(Domain $domain, bool $deleteZone, User $actor): array
    {
        $domain->loadMissing(['zone.connection', 'mailDomain']);
        $zone = $domain->zone;
        $impact = $this->impact($domain);

        if ($deleteZone && $zone && config('services.cloudflare.driver') !== 'fake') {
            // Delete remotely first: if Cloudflare refuses, nothing changes here.
            $this->factory->client($zone->connection)->deleteZone($zone->zone_id);
        }

        DB::transaction(function () use ($domain, $deleteZone, $zone, $actor) {
            $reason = 'Domain '.$domain->name.' was removed by the administrator';
            $subdomains = app(SubdomainService::class);
            Subdomain::where('domain_id', $domain->id)->whereNotIn('status', ['deleted', 'suspended'])->get()
                ->each(function (Subdomain $s) use ($deleteZone, $subdomains, $actor, $reason) {
                    if ($deleteZone) {
                        // Its DNS records go with the zone; just mark it.
                        $s->update(['status' => 'suspended', 'last_error' => $reason]);
                    } else {
                        $subdomains->suspend($actor, $s, $reason);
                    }
                });
            if ($domain->mailDomain) {
                $mailboxes = app(MailboxService::class);
                Mailbox::where('mail_domain_id', $domain->mailDomain->id)->whereNotIn('status', ['deleted', 'suspended'])->get()
                    ->each(fn (Mailbox $m) => $mailboxes->suspend($actor, $m, $reason));
            }
            $domain->update(['status' => 'archived']);
            $domain->delete();
            if ($deleteZone && $zone) {
                $zone->delete();
            }
        });

        $this->audit->log('domain.deleted', $domain, $impact + ['zone_deleted' => $deleteZone && $zone], $actor);

        return $impact;
    }

    /**
     * Removes a Cloudflare connection after a typed confirmation. Domains that used its zones stay on
     * the platform, unlinked from Cloudflare. Nothing is deleted at Cloudflare.
     */
    public function deleteConnection(CloudflareConnection $connection, User $actor): int
    {
        $domains = Domain::whereIn('cloudflare_zone_id', $connection->zones()->pluck('id'))->count();
        DB::transaction(function () use ($connection) {
            Domain::whereIn('cloudflare_zone_id', $connection->zones()->pluck('id'))->update(['cloudflare_zone_id' => null]);
            $connection->delete(); // zones are removed with it
        });
        $this->audit->log('cloudflare.connection_deleted', $connection, ['name' => $connection->name, 'domains_unlinked' => $domains], $actor);

        return $domains;
    }

    /** Throws when the typed confirmation does not match. */
    public static function assertConfirmed(?string $typed, string $expected): void
    {
        if (trim((string) $typed) !== $expected) {
            throw ServiceException::make('confirm', "Type {$expected} to confirm.", 'confirm', 422);
        }
    }
}
