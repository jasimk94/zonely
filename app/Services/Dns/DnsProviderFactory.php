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
        // A zone made in test mode ("local-…") is not in any Cloudflare account: keep it simulated.
        if (str_starts_with((string) $zone->zone_id, 'local-')) {
            return app(FakeDnsProvider::class);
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

    public function client(CloudflareConnection $connection): CloudflareClient
    {
        return new CloudflareClient($connection->api_token, $connection->account_id);
    }
}
