<?php

namespace App\Services\Dns;

use App\Models\CloudflareConnection;
use App\Models\CloudflareZone;
use App\Services\Cloudflare\CloudflareClient;
use App\Services\Cloudflare\CloudflareDnsProvider;

/** Builds the DNS provider for a zone, authenticated with that zone's connection token. */
class DnsProviderFactory
{
    public function forZone(CloudflareZone $zone): DnsProvider
    {
        if (str_starts_with((string) $zone->zone_id, 'local-')) {
            // A zone made in test mode. In real mode it is switched to the real Cloudflare zone of the
            // same name (found, or created in the account) so records really go to Cloudflare. Only the
            // demo connection (no real token) stays simulated.
            if (config('services.cloudflare.driver') === 'fake' || ! $zone->connection || str_starts_with((string) $zone->connection->api_token, 'local-')) {
                return app(FakeDnsProvider::class);
            }
            $this->makeReal($zone);
        }

        return $this->forConnection($zone->connection);
    }

    public function forConnection(CloudflareConnection $connection): DnsProvider
    {
        if (config('services.cloudflare.driver') === 'fake') {
            return app(FakeDnsProvider::class);
        }

        return new CloudflareDnsProvider($this->client($connection));
    }

    /** Turns a test-mode zone row into the real Cloudflare zone, in place (same row, same domains). */
    public function makeReal(CloudflareZone $zone): CloudflareZone
    {
        $connection = $zone->connection;
        $client = $this->client($connection);
        if (! $connection->account_id) {
            if ($account = $client->firstAccountId()) {
                $connection->update(['account_id' => $account]);
                $client = $this->client($connection->refresh());
            }
        }
        $remote = $client->forAllAccounts()->findZoneByName($zone->name)
            ?? ($connection->account_id ? $client->createZone($connection->account_id, $zone->name) : null);
        if (! $remote) {
            throw new \App\Exceptions\ProviderException('cloudflare', 'The domain '.$zone->name.' is not in your Cloudflare account. Add it under Admin → Cloudflare.', false, 404);
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($zone, $remote) {
            // A row for the real zone may already exist (from a sync): move its domains here and drop it.
            if ($other = CloudflareZone::where('zone_id', $remote['id'])->where('id', '!=', $zone->id)->first()) {
                \App\Models\Domain::withTrashed()->where('cloudflare_zone_id', $other->id)->update(['cloudflare_zone_id' => $zone->id]);
                \App\Models\DnsRecord::where('cloudflare_zone_id', $other->id)->update(['cloudflare_zone_id' => $zone->id]);
                $other->delete();
            }
            $zone->update([
                'zone_id' => $remote['id'],
                'status' => $remote['status'] ?? 'pending',
                'name_servers' => $remote['name_servers'] ?? [],
                'original_name_servers' => $remote['original_name_servers'] ?? [],
                'last_synced_at' => now(),
            ]);
        });

        return $zone;
    }

    public function client(CloudflareConnection $connection): CloudflareClient
    {
        return new CloudflareClient($connection->api_token, $connection->account_id);
    }
}
