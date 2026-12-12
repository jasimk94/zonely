<?php

namespace App\Jobs;

use App\Exceptions\ProviderException;
use App\Models\CloudflareZone;
use App\Models\DnsRecord;
use App\Models\Subdomain;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Removes DNS for a subdomain, then (optionally) deletes the subdomain row. Idempotent. */
class DeleteSubdomainDns implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(
        public int $subdomainId,
        public ?int $zoneId = null,
        public ?string $recordId = null,
        public bool $deleteRow = true,
    ) {}

    public function handle(DnsProviderFactory $factory, AuditLogger $audit): void
    {
        $subdomain = Subdomain::withTrashed()->with('domain.zone.connection')->find($this->subdomainId);
        if (! $subdomain) {
            return;
        }
        $zone = $this->zoneId ? CloudflareZone::with('connection')->find($this->zoneId) : $subdomain->domain?->zone;
        $recordId = $this->recordId ?? $subdomain->cloudflare_record_id;

        if ($zone && $recordId) {
            try {
                $factory->forZone($zone)->deleteRecord($zone->zone_id, $recordId);
            } catch (ProviderException $e) {
                if ($e->retryable) {
                    throw $e; // let the queue retry with backoff
                }
                $subdomain->update(['last_error' => $e->safeMessage]);
                $audit->log('subdomain.dns_delete_failed', $subdomain, ['reason' => $e->safeMessage]);

                return;
            }
        }

        if (! $this->deleteRow) {
            DnsRecord::where('provider_record_id', $recordId)->delete();

            return;
        }

        DnsRecord::where('subdomain_id', $subdomain->id)->delete();
        $audit->log('subdomain.deleted', $subdomain, ['fqdn' => $subdomain->fqdn]);
        // Hard delete frees the FQDN for re-registration; history remains in the audit log.
        $subdomain->forceDelete();
    }
}
