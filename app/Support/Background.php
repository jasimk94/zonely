<?php

namespace App\Support;

use App\Exceptions\ProviderException;
use App\Models\CloudflareConnection;
use App\Models\Domain;
use App\Services\Cloudflare\CloudflareConnectionService;
use App\Services\Mail\BuiltInMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Background work that must happen even on hosts without a running queue worker or cron job.
 *
 *  - dispatch(): queue the job when a worker is alive; otherwise run it right after the page is sent
 *    ("direct mode"), so DNS records, mail setup and outgoing mail never wait for a missing worker.
 *  - autoSync(): keep the domain list in step with Cloudflare when an admin opens the panel.
 *  - heartbeats tell the admin panel whether cron and the queue worker are running.
 */
class Background
{
    public const QUEUE_HEARTBEAT = 'heartbeat:queue';

    public const SCHEDULER_HEARTBEAT = 'heartbeat:scheduler';

    public static function dispatch(object $job, bool $afterCommit = false): void
    {
        if (self::queueAlive()) {
            $pending = dispatch($job);
            if ($afterCommit) {
                $pending->afterCommit();
            }

            return;
        }
        // No worker: run it ourselves once the response has been sent (and any transaction committed).
        dispatch($job)->afterResponse();
    }

    /** A worker processed the queue in the last 3 minutes (or the queue runs inline anyway). */
    public static function queueAlive(): bool
    {
        if (config('queue.default') === 'sync') {
            return true;
        }

        return now()->timestamp - (int) Cache::get(self::QUEUE_HEARTBEAT, 0) < 180;
    }

    public static function schedulerAlive(): bool
    {
        return now()->timestamp - (int) Cache::get(self::SCHEDULER_HEARTBEAT, 0) < 180;
    }

    public static function queueBeat(): void
    {
        if (now()->timestamp - (int) Cache::get(self::QUEUE_HEARTBEAT, 0) > 30) {
            Cache::put(self::QUEUE_HEARTBEAT, now()->timestamp, 86400);
        }
    }

    /** At most every 5 minutes, after the response: sync Cloudflare and finish pending mail setup. */
    public static function autoSync(): void
    {
        if (app()->runningUnitTests() || ! Cache::add('cloudflare:autosync', 1, 300)) {
            return;
        }
        app()->terminating(fn () => rescue(fn () => self::syncCloudflare(), null, true));
    }

    /** Run setup again for every failed customer domain and every failed mail domain. Returns the count. */
    public static function retryFailed(): int
    {
        $count = 0;
        foreach (\App\Models\Subdomain::where('status', 'failed')->limit(500)->get() as $sub) {
            $sub->update(['status' => 'pending', 'last_error' => null, 'provision_attempts' => 0]);
            self::dispatch(new \App\Jobs\ProvisionSubdomainDns($sub->id));
            $count++;
        }
        foreach (\App\Models\MailDomain::where('routing_status', 'failed')->with('domain')->get() as $md) {
            if ($md->domain && $md->domain->cloudflare_zone_id) {
                $md->update(['routing_status' => 'pending', 'routing_error' => null]);
                self::dispatch(new \App\Jobs\SetupMailRouting($md->id));
                $count++;
            }
        }

        return $count;
    }

    /**
     * Makes sure every record the panel shows as active really exists in Cloudflare. A customer name
     * whose main record is missing is set up again; a missing extra record is created again.
     * Returns [checked, repaired].
     */
    public static function verifyDnsRecords(int $limit = 300): array
    {
        if (config('services.cloudflare.driver') === 'fake') {
            return [0, 0];
        }
        $factory = app(\App\Services\Dns\DnsProviderFactory::class);
        $checked = 0;
        $repaired = 0;
        $subs = \App\Models\Subdomain::where('status', 'active')->where(fn ($q) => $q->whereNull('nameserver_mode')->orWhere('nameserver_mode', '!=', 'custom'))
            ->with('domain.zone.connection')->orderBy('updated_at')->limit($limit)->get();
        foreach ($subs as $sub) {
            $zone = $sub->domain?->zone;
            if (! $zone || ! $zone->connection || str_starts_with((string) $zone->connection->api_token, 'local-')) {
                continue;
            }
            try {
                $provider = $factory->forZone($zone); // also turns a test zone into the real one
                $checked++;
                $exists = self::isCloudflareId($sub->cloudflare_record_id) ? $provider->getRecord($zone->zone_id, $sub->cloudflare_record_id) : null;
                if (! $exists) {
                    $sub->update(['status' => 'pending', 'cloudflare_record_id' => null, 'last_error' => null, 'provision_attempts' => 0]);
                    self::dispatch(new \App\Jobs\ProvisionSubdomainDns($sub->id));
                    $repaired++;
                }
                foreach (\App\Models\DnsRecord::where('subdomain_id', $sub->id)->where('purpose', 'custom')->where('status', 'active')->get() as $row) {
                    if (self::isCloudflareId($row->provider_record_id) && $provider->getRecord($zone->zone_id, $row->provider_record_id)) {
                        continue;
                    }
                    $created = $provider->createRecord($zone->zone_id, new \App\Services\Dns\DnsRecordData($row->type, $row->name, $row->content, (int) ($row->ttl ?: 1), (bool) $row->proxied, $row->priority, null, 'subdomain:'.$sub->public_id));
                    $row->update(['provider_record_id' => $created->id, 'cloudflare_zone_id' => $zone->id, 'last_error' => null]);
                    $repaired++;
                }
            } catch (ProviderException $e) {
                $sub->update(['last_error' => $e->safeMessage]);
            }
        }

        return [$checked, $repaired];
    }

    /** Cloudflare ids are 32 hex characters; anything else was made by the test simulator. */
    private static function isCloudflareId(?string $id): bool
    {
        return (bool) preg_match('/^[0-9a-f]{32}$/i', (string) $id);
    }

    /** Sync every connection and make sure every Mail-enabled domain has its mail set up. */
    public static function syncCloudflare(): array
    {
        $out = [];
        $service = app(CloudflareConnectionService::class);
        foreach (CloudflareConnection::where('status', '!=', 'disabled')->get() as $connection) {
            if (config('services.cloudflare.driver') !== 'fake' && str_starts_with((string) $connection->api_token, 'local-')) {
                continue; // demo connection from the seeder: no real token
            }
            try {
                [$zones, $imported] = $service->syncAndImport($connection);
                $out[] = "{$connection->name}: {$zones} zone(s), {$imported} new domain(s)";
            } catch (ProviderException $e) {
                $connection->update(['last_error' => $e->safeMessage]);
                $out[] = "{$connection->name}: {$e->safeMessage}";
            }
        }
        foreach (\App\Models\MailDomain::whereIn('id', \App\Models\DnsRecord::where('type', 'MX')->where('status', '!=', 'deleted')->where('content', 'like', '%.example')->select('mail_domain_id'))->get() as $md) {
            rescue(fn () => app(\App\Services\Mail\MailRoutingService::class)->removePlaceholderMx($md), null, true);
        }
        if (Cache::add('cloudflare:verify-records', 1, 3600)) {
            [$checked, $repaired] = self::verifyDnsRecords();
            $out[] = "Checked {$checked} customer domain(s) in Cloudflare, repaired {$repaired} missing record(s)";
        }
        // Failed setups (e.g. a token permission added later in Cloudflare) are retried once an hour.
        if (Cache::add('cloudflare:retry-failed', 1, 3600)) {
            $out[] = 'Retried '.self::retryFailed().' failed setup(s)';
        }
        $out[] = 'Mail setup started for '.self::ensureMail().' domain(s)';
        $out[] = 'Fetched '.rescue(fn () => \App\Services\Mail\BuiltInMail::pull(), 0, true).' message(s) stored in Cloudflare';
        Cache::put('cloudflare:last_sync', now()->timestamp, 86400 * 7);

        return $out;
    }

    /**
     * Domains with Mail ON whose built-in mail is missing, not finished, or (once an hour) failed:
     * run the Cloudflare mail setup again. Returns how many were started.
     */
    public static function ensureMail(): int
    {
        $n = 0;
        Domain::whereNotNull('cloudflare_zone_id')->whereHas('capabilities', fn ($q) => $q->where('mail_enabled', true))
            ->with(['mailDomain.provider', 'zone'])->get()
            ->each(function (Domain $d) use (&$n) {
                $md = $d->mailDomain;
                $retryFailed = $md && $md->routing_status === 'failed' && (! $md->routing_checked_at || $md->routing_checked_at->lt(now()->subHour()));
                $needs = ! $md || $md->provider?->driver !== 'local_mail' || in_array($md->routing_status, ['none', 'pending'], true) || $retryFailed;
                if ($needs && $d->zone?->isActive()) {
                    try {
                        BuiltInMail::enableForDomain($d);
                        $n++;
                    } catch (\Throwable $e) {
                        Log::warning('Mail setup could not start', ['domain' => $d->name, 'error' => $e->getMessage()]);
                    }
                }
            });

        return $n;
    }
}
