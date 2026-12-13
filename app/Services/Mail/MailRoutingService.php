<?php

namespace App\Services\Mail;

use App\Exceptions\ProviderException;
use App\Jobs\PublishMailDnsRecords;
use App\Models\CloudflareConnection;
use App\Models\MailDomain;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Support\Background;

/**
 * Makes a domain receive mail into the built-in mail server, through the Cloudflare API:
 *   1. deploys (once per Cloudflare account) the Worker that signs each message and posts it here,
 *   2. turns on Email Routing for the zone (Cloudflare adds and locks its own MX and SPF records),
 *   3. routes every address of the zone (catch-all) to that Worker,
 *   4. publishes any extra records the admin added (for example DKIM from the SMTP provider).
 * Every step is idempotent, so it can run again at any time.
 */
class MailRoutingService
{
    public function __construct(private DnsProviderFactory $factory, private AuditLogger $audit) {}

    public function setup(MailDomain $mailDomain): MailDomain
    {
        $mailDomain->loadMissing('domain.zone.connection');
        $zone = $mailDomain->domain?->zone;
        if (! $zone || ! $zone->connection) {
            return $this->fail($mailDomain, 'This domain is not linked to a Cloudflare zone. Connect Cloudflare and sync domains first.');
        }
        if (! $zone->isActive()) {
            return $this->fail($mailDomain, 'The Cloudflare zone is not active yet (nameservers not changed at the registrar).');
        }

        if (config('services.cloudflare.driver') === 'fake' || str_starts_with((string) $zone->zone_id, 'local-')) {
            // Test mode (or a test zone): no Cloudflare calls; behave as if routing were set up.
            $this->rememberWorker($zone->connection, 'fake');

            return $this->succeed($mailDomain);
        }

        $connection = $zone->connection;
        $client = $this->factory->client($connection);
        try {
            if (! $connection->account_id) {
                $accountId = $client->getZone($zone->zone_id)['account']['id'] ?? null;
                if (! $accountId) {
                    return $this->fail($mailDomain, 'Could not find the Cloudflare account id for this zone.');
                }
                $connection->update(['account_id' => $accountId]);
                $client = $this->factory->client($connection->refresh());
            }

            $worker = BuiltInMail::workerName();
            $script = (string) file_get_contents(base_path('deploy/cloudflare-email-worker.js'));
            $url = BuiltInMail::inboundUrl();
            $secret = BuiltInMail::inboundSecret();
            $fingerprint = hash('sha256', $worker.'|'.$url.'|'.$secret.'|'.hash('sha256', $script));
            if (($connection->settings['mail_worker_fingerprint'] ?? null) !== $fingerprint) {
                $client->uploadWorker($connection->account_id, $worker, $script, [
                    ['type' => 'plain_text', 'name' => 'ZONELY_URL', 'text' => $url],
                    ['type' => 'secret_text', 'name' => 'ZONELY_SECRET', 'text' => $secret],
                ]);
                $this->rememberWorker($connection, $fingerprint);
                $this->audit->log('mail.worker_deployed', $connection, ['worker' => $worker]);
            }

            $routing = $client->getEmailRouting($zone->zone_id);
            if (! ($routing['enabled'] ?? false)) {
                $client->enableEmailRouting($zone->zone_id);
            }
            $client->setCatchAllWorker($zone->zone_id, $worker);
        } catch (ProviderException $e) {
            $this->fail($mailDomain, $e->safeMessage);
            if ($e->retryable) {
                throw $e;
            }

            return $mailDomain;
        }

        return $this->succeed($mailDomain);
    }

    private function succeed(MailDomain $mailDomain): MailDomain
    {
        $mailDomain->update(['routing_status' => 'active', 'routing_error' => null, 'routing_checked_at' => now()]);
        $this->audit->log('mail_domain.routing_ready', $mailDomain, ['domain' => $mailDomain->domain?->name]);
        if (! empty($mailDomain->provider?->dns_records)) {
            Background::dispatch(new PublishMailDnsRecords($mailDomain->id));
        }

        return $mailDomain;
    }

    private function fail(MailDomain $mailDomain, string $reason): MailDomain
    {
        $mailDomain->update(['routing_status' => 'failed', 'routing_error' => $reason, 'routing_checked_at' => now()]);
        $this->audit->log('mail_domain.routing_failed', $mailDomain, ['reason' => $reason]);

        return $mailDomain;
    }

    private function rememberWorker(CloudflareConnection $connection, string $fingerprint): void
    {
        $connection->update(['settings' => array_merge((array) $connection->settings, [
            'mail_worker' => BuiltInMail::workerName(),
            'mail_worker_fingerprint' => $fingerprint,
            'mail_worker_deployed_at' => now()->toIso8601String(),
        ])]);
    }
}
