<?php

namespace App\Jobs;

use App\Models\DnsRecord;
use App\Models\Subdomain;
use App\Services\Dns\DnsProviderFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Suspension removes the live DNS record but keeps the subdomain reserved for its owner. */
class SuspendSubdomainDns implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $subdomainId) {}

    public function handle(DnsProviderFactory $factory): void
    {
        $subdomain = Subdomain::with('domain.zone.connection')->find($this->subdomainId);
        if (! $subdomain || $subdomain->status !== 'suspended' || ! $subdomain->cloudflare_record_id) {
            return;
        }
        $zone = $subdomain->domain->zone;
        if ($zone) {
            $factory->forZone($zone)->deleteRecord($zone->zone_id, $subdomain->cloudflare_record_id);
        }
        DnsRecord::where('subdomain_id', $subdomain->id)->update(['status' => 'deleted']);
        $subdomain->update(['cloudflare_record_id' => null]);
    }
}
