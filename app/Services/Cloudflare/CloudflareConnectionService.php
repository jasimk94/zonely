<?php

namespace App\Services\Cloudflare;

use App\Exceptions\ProviderException;
use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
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

            return $connection->zones()->count();
        }

        $zones = $this->factory->client($connection)->listZones();
        foreach ($zones as $z) {
            CloudflareZone::updateOrCreate(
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
        }
        $this->audit->log('cloudflare.zones_synced', $connection, ['count' => count($zones)]);

        return count($zones);
    }

    /** Fake-mode helper so local environments can register a zone without the API. */
    public function addLocalZone(CloudflareConnection $connection, string $name): CloudflareZone
    {
        return CloudflareZone::firstOrCreate(
            ['name' => strtolower($name), 'cloudflare_connection_id' => $connection->id],
            ['zone_id' => 'local-'.Str::lower(Str::random(24)), 'status' => 'active', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'], 'last_synced_at' => now()]
        );
    }
}
