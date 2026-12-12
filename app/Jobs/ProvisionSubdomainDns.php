<?php

namespace App\Jobs;

use App\Exceptions\ProviderException;
use App\Models\DnsRecord;
use App\Models\Subdomain;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Services\Dns\DnsRecordData;
use App\Services\Notifications\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Creates or updates the subdomain's DNS record in Cloudflare. Idempotent:
 * - an existing record id is updated in place,
 * - a record left behind by a partial failure is adopted instead of duplicated.
 */
class ProvisionSubdomainDns implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 300;

    public function __construct(public int $subdomainId) {}

    public function uniqueId(): string
    {
        return 'subdomain-dns-'.$this->subdomainId;
    }

    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function handle(DnsProviderFactory $factory, AuditLogger $audit, Notifier $notifier): void
    {
        $subdomain = Subdomain::with('domain.zone.connection', 'user')->find($this->subdomainId);
        if (! $subdomain || $subdomain->status !== 'pending') {
            return;
        }
        $zone = $subdomain->domain->zone;
        if (! $zone) {
            $this->markFailed($subdomain, 'The parent domain is not connected to a Cloudflare zone.', $audit, $notifier);

            return;
        }

        $provider = $factory->forZone($zone);
        $record = new DnsRecordData($subdomain->record_type, $subdomain->fqdn, $subdomain->target, $subdomain->ttl, $subdomain->proxied, null, null, 'subdomain:'.$subdomain->public_id);
        $subdomain->increment('provision_attempts');

        try {
            $result = null;
            if ($subdomain->cloudflare_record_id && $provider->getRecord($zone->zone_id, $subdomain->cloudflare_record_id)) {
                $result = $provider->updateRecord($zone->zone_id, $subdomain->cloudflare_record_id, $record);
            } else {
                foreach (['A', 'AAAA', 'CNAME'] as $type) {
                    $existing = $provider->findRecord($zone->zone_id, $type, $subdomain->fqdn);
                    if ($existing && str_contains((string) $existing->comment, $subdomain->public_id)) {
                        $result = $existing->type === $record->type
                            ? $provider->updateRecord($zone->zone_id, $existing->id, $record)
                            : null;
                        if (! $result) {
                            $provider->deleteRecord($zone->zone_id, $existing->id);
                        }
                        break;
                    } elseif ($existing) {
                        throw new ProviderException('cloudflare', 'A conflicting DNS record already exists for this name.', false, 409);
                    }
                }
                $result ??= $provider->createRecord($zone->zone_id, $record);
            }
        } catch (ProviderException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $subdomain->update(['last_error' => $e->safeMessage]);
                $this->release($this->backoff()[$this->attempts() - 1] ?? 300);

                return;
            }
            $this->markFailed($subdomain, $e->safeMessage, $audit, $notifier);

            return;
        }

        $isFirstProvision = $subdomain->cloudflare_record_id === null;
        $subdomain->update([
            'cloudflare_record_id' => $result->id,
            'status' => 'active',
            'last_error' => null,
        ]);

        DnsRecord::updateOrCreate(
            ['subdomain_id' => $subdomain->id, 'purpose' => 'subdomain'],
            [
                'cloudflare_zone_id' => $zone->id, 'domain_id' => $subdomain->domain_id, 'provider_record_id' => $result->id,
                'type' => $result->type, 'name' => $result->name, 'content' => $result->content, 'ttl' => $result->ttl,
                'proxied' => $result->proxied, 'status' => 'active', 'created_by' => $subdomain->user_id,
            ]
        );

        $audit->log('subdomain.dns_provisioned', $subdomain, ['record_id' => $result->id, 'zone' => $zone->zone_id], $subdomain->user);
        if ($isFirstProvision) {
            $notifier->send($subdomain->user, 'subdomain_created', ['fqdn' => $subdomain->fqdn]);
        }

        VerifySubdomainDns::dispatch($subdomain->id)->delay(now()->addSeconds(30));
    }

    public function failed(Throwable $e): void
    {
        $subdomain = Subdomain::find($this->subdomainId);
        if ($subdomain && $subdomain->status === 'pending') {
            $subdomain->update(['status' => 'failed', 'last_error' => 'Provisioning failed unexpectedly. Please retry.']);
        }
    }

    private function markFailed(Subdomain $subdomain, string $reason, AuditLogger $audit, Notifier $notifier): void
    {
        $subdomain->update(['status' => 'failed', 'last_error' => $reason]);
        $audit->log('subdomain.dns_failed', $subdomain, ['reason' => $reason], $subdomain->user);
        $notifier->send($subdomain->user, 'subdomain_failed', ['fqdn' => $subdomain->fqdn, 'reason' => $reason]);
    }
}
