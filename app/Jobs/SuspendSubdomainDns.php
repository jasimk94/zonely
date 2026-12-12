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
        if (! $subdomain || ! in_array($subdomain->status, ['suspended', 'expired'], true)) {
            return;
        }
        $zone = $subdomain->domain->zone;
        if ($zone) {
            $provider = $factory->forZone($zone);
            $ids = array_filter(array_merge([$subdomain->cloudflare_record_id], $subdomain->ns_record_ids ?? []));
            foreach ($ids as $id) {
                $provider->deleteRecord($zone->zone_id, $id);
            }
            // The customer's extra records are withdrawn too (and restored on resume/renewal).
            DnsRecord::where('subdomain_id', $subdomain->id)->where('purpose', 'custom')->where('status', 'active')->each(function (DnsRecord $r) use ($provider, $zone) {
                if ($r->provider_record_id) {
                    $provider->deleteRecord($zone->zone_id, $r->provider_record_id);
                }
                $r->update(['status' => 'suspended', 'provider_record_id' => null]);
            });
        }
        DnsRecord::where('subdomain_id', $subdomain->id)->where('purpose', 'subdomain')->update(['status' => 'deleted']);
        $subdomain->update(['cloudflare_record_id' => null, 'ns_record_ids' => null]);
    }
}
