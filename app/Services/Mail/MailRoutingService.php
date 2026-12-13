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

        $this->removePlaceholderMx($mailDomain);

        if (str_starts_with((string) $zone->zone_id, 'local-') && config('services.cloudflare.driver') !== 'fake' && ! str_starts_with((string) $zone->connection->api_token, 'local-')) {
            try {
                $this->factory->makeReal($zone); // a test-mode zone: use the real Cloudflare zone
            } catch (ProviderException $e) {
                return $this->fail($mailDomain, $e->safeMessage);
            }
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
            $push = BuiltInMail::isPublicUrl($url);

            // Pull mode store: a Workers KV namespace the Worker writes mail into and this app reads.
            $ns = $connection->settings['mail_kv_namespace'] ?? null;
            if (! $ns) {
                try {
                    $ns = $client->ensureKvNamespace($connection->account_id, BuiltInMail::KV_TITLE);
                    $this->remember($connection, ['mail_kv_namespace' => $ns, 'mail_kv_error' => null]);
                } catch (ProviderException $e) {
                    if ($e->retryable) {
                        throw $e;
                    }
                    $this->remember($connection, ['mail_kv_error' => $e->safeMessage]);
                    $ns = null; // carry on: the Cloudflare part is still set up below
                }
            }

            $fingerprint = hash('sha256', $worker.'|'.$url.'|'.$secret.'|'.($push ? 1 : 0).'|'.$ns.'|'.hash('sha256', $script));
            if (($connection->settings['mail_worker_fingerprint'] ?? null) !== $fingerprint) {
                $bindings = [
                    ['type' => 'plain_text', 'name' => 'ZONELY_URL', 'text' => $url],
                    ['type' => 'plain_text', 'name' => 'ZONELY_PUSH', 'text' => $push ? '1' : '0'],
                    ['type' => 'secret_text', 'name' => 'ZONELY_SECRET', 'text' => $secret],
                ];
                if ($ns) {
                    $bindings[] = ['type' => 'kv_namespace', 'name' => 'MAIL_QUEUE', 'namespace_id' => $ns];
                }
                $client->uploadWorker($connection->account_id, $worker, $script, $bindings);
                $this->rememberWorker($connection, $fingerprint);
                $this->audit->log('mail.worker_deployed', $connection, ['worker' => $worker]);
            }

            $routing = $client->getEmailRouting($zone->zone_id);
            if (! ($routing['enabled'] ?? false)) {
                $client->enableEmailRouting($zone->zone_id);
            }
            $client->setCatchAllWorker($zone->zone_id, $worker);

            if (! $push && ! $ns) {
                return $this->fail($mailDomain, 'Cloudflare is set up (Email Routing ON, Cloudflare MX and SPF records added, all addresses go to the Worker). One step left to receive mail: this site ('.parse_url($url, PHP_URL_HOST).') is not public, so the token needs the permission Account → Workers KV Storage → Edit (with your account under Account Resources). Add it in Cloudflare; setup then completes by itself within the hour, or click “Run setup again”. Alternatively set a public https address on this page.');
            }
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

    /**
     * Older versions copied a placeholder MX ("*.example") from the demo data onto real domains.
     * Cloudflare Email Routing owns the MX records, so such placeholders are removed: from Cloudflare
     * when they are there (only an MX with exactly that placeholder value), and from the record list.
     */
    public function removePlaceholderMx(MailDomain $mailDomain): int
    {
        $rows = \App\Models\DnsRecord::where('mail_domain_id', $mailDomain->id)->where('type', 'MX')
            ->where('status', '!=', 'deleted')->where('content', 'like', '%.example')->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        $zone = $mailDomain->domain?->zone;
        $provider = $zone ? $this->factory->forZone($zone) : null;
        foreach ($rows as $row) {
            if ($provider && $zone) {
                try {
                    $remote = $provider->findRecord($zone->zone_id, 'MX', $row->name);
                    if ($remote && rtrim(strtolower((string) $remote->content), '.') === rtrim(strtolower($row->content), '.')) {
                        $provider->deleteRecord($zone->zone_id, $remote->id);
                    }
                } catch (ProviderException) {
                    // not removable now (e.g. token permission): the local row is still retired below
                }
            }
            $row->update(['status' => 'deleted', 'last_error' => 'Placeholder MX removed: Cloudflare Email Routing manages MX.']);
        }
        $this->audit->log('mail_domain.placeholder_mx_removed', $mailDomain, ['count' => $rows->count()]);

        return $rows->count();
    }

    private function remember(CloudflareConnection $connection, array $values): void
    {
        $connection->update(['settings' => array_merge((array) $connection->refresh()->settings, $values)]);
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
