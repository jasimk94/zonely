<?php

namespace App\Jobs;

use App\Exceptions\ProviderException;
use App\Models\DnsRecord;
use App\Models\Subdomain;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Services\Dns\DnsRecordData;
use App\Support\Background;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Applies the domain's nameserver mode in the parent Cloudflare zone:
 *  - custom:   delegate the name with NS records (main + customer records are withdrawn, since a delegated
 *              name cannot have other records in the parent zone),
 *  - platform: remove the NS delegation and re-provision the main record on platform DNS.
 * This changes DNS inside the parent zone only; it does not change any registrar-level nameservers.
 */
class ApplySubdomainNameservers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public int $subdomainId) {}

    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function handle(DnsProviderFactory $factory, AuditLogger $audit): void
    {
        $subdomain = Subdomain::with('domain.zone.connection', 'user')->find($this->subdomainId);
        if (! $subdomain || ! in_array($subdomain->status, ['pending', 'active'], true)) {
            return;
        }
        $zone = $subdomain->domain->zone;
        if (! $zone) {
            $subdomain->update(['status' => 'failed', 'last_error' => 'The parent domain is not connected to a Cloudflare zone.']);

            return;
        }
        $provider = $factory->forZone($zone);

        try {
            foreach ($subdomain->ns_record_ids ?? [] as $id) {
                $provider->deleteRecord($zone->zone_id, $id);
            }

            if ($subdomain->nameserver_mode !== 'custom') {
                $subdomain->update(['ns_record_ids' => null, 'status' => 'pending', 'last_error' => null, 'provision_attempts' => 0]);
                $audit->log('domain.nameservers_platform', $subdomain, [], $subdomain->user);
                Background::dispatch(new ProvisionSubdomainDns($subdomain->id));

                return;
            }

            if ($subdomain->cloudflare_record_id) {
                $provider->deleteRecord($zone->zone_id, $subdomain->cloudflare_record_id);
            }
            DnsRecord::where('subdomain_id', $subdomain->id)->where('purpose', 'subdomain')->update(['status' => 'deleted']);
            DnsRecord::where('subdomain_id', $subdomain->id)->where('purpose', 'custom')->whereIn('status', ['active', 'suspended'])->each(function (DnsRecord $r) use ($provider, $zone) {
                if ($r->provider_record_id) {
                    $provider->deleteRecord($zone->zone_id, $r->provider_record_id);
                }
                $r->update(['status' => 'deleted', 'provider_record_id' => null]);
            });

            $ids = [];
            foreach ($subdomain->nameservers ?? [] as $ns) {
                $ids[] = $provider->createRecord($zone->zone_id, new DnsRecordData('NS', $subdomain->fqdn, $ns, 3600, false, null, null, 'nameserver:'.$subdomain->public_id))->id;
            }
        } catch (ProviderException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $subdomain->update(['last_error' => $e->safeMessage]);
                $this->release($this->backoff()[$this->attempts() - 1] ?? 300);

                return;
            }
            $subdomain->update(['status' => 'failed', 'last_error' => $e->safeMessage]);
            $audit->log('domain.nameservers_failed', $subdomain, ['reason' => $e->safeMessage], $subdomain->user);

            return;
        }

        $subdomain->update(['cloudflare_record_id' => null, 'ns_record_ids' => $ids, 'status' => 'active', 'last_error' => null]);
        $audit->log('domain.nameservers_applied', $subdomain, ['nameservers' => $subdomain->nameservers], $subdomain->user);
    }
}
