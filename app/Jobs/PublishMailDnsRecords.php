<?php

namespace App\Jobs;

use App\Exceptions\ProviderException;
use App\Models\DnsRecord;
use App\Models\MailDomain;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Services\MailProviders\MailProviderManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Publishes the mail provider's exact DNS records through Cloudflare. Idempotent: records that
 * already exist with the same type/name/content are adopted rather than duplicated.
 */
class PublishMailDnsRecords implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $mailDomainId) {}

    public function uniqueId(): string
    {
        return 'mail-dns-'.$this->mailDomainId;
    }

    public function handle(DnsProviderFactory $factory, MailProviderManager $providers, AuditLogger $audit): void
    {
        $mailDomain = MailDomain::with('domain.zone.connection', 'provider')->find($this->mailDomainId);
        $zone = $mailDomain?->domain?->zone;
        if (! $mailDomain || ! $zone) {
            return;
        }
        $dns = $factory->forZone($zone);
        $published = 0;

        foreach ($providers->for($mailDomain->provider)->requiredDnsRecords($mailDomain) as $item) {
            $rec = $item['record'];
            $row = DnsRecord::firstOrNew([
                'mail_domain_id' => $mailDomain->id, 'type' => $rec->type, 'name' => $rec->name, 'content' => $rec->content,
            ]);
            $row->fill([
                'cloudflare_zone_id' => $zone->id, 'domain_id' => $mailDomain->domain_id, 'ttl' => $rec->ttl, 'priority' => $rec->priority,
                'purpose' => $item['purpose'], 'is_critical' => true,
            ]);
            if ($row->status === 'active' && $row->provider_record_id) {
                continue;
            }
            try {
                $existing = collect($dns->listRecords($zone->zone_id, ['type' => $rec->type, 'name' => $rec->name]))
                    ->first(fn ($r) => trim($r->content, '"') === trim($rec->content, '"'));
                $result = $existing ?? $dns->createRecord($zone->zone_id, $rec);
                $row->fill(['provider_record_id' => $result->id, 'status' => 'active', 'last_error' => null])->save();
                $published++;
            } catch (ProviderException $e) {
                $row->fill(['status' => 'failed', 'last_error' => $e->safeMessage])->save();
                if ($e->retryable) {
                    throw $e;
                }
            }
        }

        $audit->log('mail_domain.dns_published', $mailDomain, ['published' => $published]);
        CheckMailDns::dispatch($mailDomain->id)->delay(now()->addMinute());
    }
}
