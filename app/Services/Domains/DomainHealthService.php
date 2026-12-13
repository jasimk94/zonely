<?php

namespace App\Services\Domains;

use App\Exceptions\ProviderException;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Services\Dns\DnsProviderFactory;
use App\Services\Dns\DnsResolver;
use App\Services\Mail\BuiltInMail;
use Illuminate\Support\Facades\Cache;

/**
 * "Test domain": checks that a Cloudflare domain really works — zone status, nameservers (assigned by
 * Cloudflare vs. what the internet sees), the Domain service, and the mail path into the built-in server.
 * Each check is ok / warn / fail with a plain explanation. Results are kept for a day.
 */
class DomainHealthService
{
    public function __construct(private DnsProviderFactory $factory, private DnsResolver $resolver) {}

    public static function cached(Domain $domain): ?array
    {
        return Cache::get(self::key($domain));
    }

    public function run(Domain $domain): array
    {
        $domain->loadMissing(['capabilities', 'zone.connection', 'mailDomain.provider']);
        $checks = [];
        $zone = $domain->zone;
        $real = config('services.cloudflare.driver') !== 'fake';
        // A zone left over from test mode has simulated nameservers: in real mode replace it with the
        // real Cloudflare zone of the same name (found, or created in the account).
        if ($zone && $real && str_starts_with((string) $zone->zone_id, 'local-') && $zone->connection && ! str_starts_with((string) $zone->connection->api_token, 'local-')) {
            try {
                app(\App\Services\Cloudflare\CloudflareDomainManager::class)->ensureZone($zone->connection, $domain->name);
                $domain->refresh()->load(['capabilities', 'zone.connection', 'mailDomain.provider']);
                $zone = $domain->zone;
                $checks[] = $this->check('Cloudflare zone', 'info', 'The test-mode zone was replaced by the real Cloudflare zone; the nameservers below are the real ones.');
            } catch (ProviderException $e) {
                $checks[] = $this->check('Cloudflare API', 'fail', 'Could not load the real zone: '.$e->safeMessage);
            }
        }
        $testZone = $zone && (! $real || str_starts_with((string) $zone->zone_id, 'local-'));
        $client = $zone && ! $testZone ? $this->factory->client($zone->connection) : null;

        // 1. Cloudflare zone
        if (! $zone) {
            $checks[] = $this->check('Cloudflare', 'fail', 'Not linked to a Cloudflare zone. Add it to Cloudflare from this panel (Cloudflare → Add domain) or pick its zone in Settings.');
        } else {
            if ($client) {
                try {
                    $remote = $client->getZone($zone->zone_id);
                    $zone->update(['status' => $remote['status'] ?? $zone->status, 'name_servers' => $remote['name_servers'] ?? $zone->name_servers, 'last_synced_at' => now()]);
                    if (! $zone->isActive()) {
                        rescue(fn () => $client->recheckNameservers($zone->zone_id), null, false);
                    }
                } catch (ProviderException $e) {
                    $checks[] = $this->check('Cloudflare API', 'fail', $e->safeMessage);
                }
            }
            if ($zone->isActive()) {
                $checks[] = $this->check('Cloudflare zone', 'ok', 'Active in Cloudflare'.($testZone ? ' (test mode: simulated)' : '').'.');
                if ($domain->status === 'pending') {
                    $domain->update(['status' => 'active', 'dns_status' => 'active']);
                }
            } else {
                $checks[] = $this->check('Cloudflare zone', 'warn', 'Status “'.$zone->status.'”: Cloudflare is waiting for the nameserver change at your registrar.');
            }

            // 2. Nameservers
            $assigned = array_map('strtolower', (array) $zone->name_servers);
            $live = $this->resolver->lookup($domain->name, 'NS');
            if ($testZone) {
                $checks[] = $this->check('Nameservers', 'fail', 'These nameservers ('.implode(', ', $assigned).') are simulated by test mode and are NOT your real Cloudflare nameservers'
                    .($live ? '. The internet sees: '.implode(', ', $live) : '').'. Go to Admin → Cloudflare → “Switch to Real Cloudflare”, then run this test again to see the real ones.');
            } elseif (! $assigned) {
                $checks[] = $this->check('Nameservers', 'warn', 'Cloudflare has not reported nameservers yet. Click “Sync domains now” on the Cloudflare page.');
            } elseif (! $live) {
                $checks[] = $this->check('Nameservers', $zone->isActive() ? 'ok' : 'warn', 'Set at your registrar: '.implode(', ', $assigned).'. (No public NS answer could be read from this server.)');
            } elseif (! array_diff($assigned, $live)) {
                $checks[] = $this->check('Nameservers', 'ok', 'The internet sees Cloudflare’s nameservers: '.implode(', ', $live).'.');
            } else {
                $checks[] = $this->check('Nameservers', 'fail', 'The internet sees '.implode(', ', $live).' but Cloudflare assigned '.implode(', ', $assigned).'. '
                    .(collect($live)->every(fn ($n) => str_ends_with($n, '.ns.cloudflare.com'))
                        ? 'Those are Cloudflare nameservers of a different Cloudflare account (or an older zone). Either set the two shown here at your registrar, or connect the API token of the account that owns those nameservers.'
                        : 'Change them at your registrar to the two shown here.').' Changes can take up to 24 hours.');
            }
        }

        // 3. Domain service (customer names under this domain)
        $caps = $domain->capabilities;
        if ($caps?->subdomain_enabled) {
            $active = Subdomain::where('domain_id', $domain->id)->where('status', 'active')->count();
            $failed = Subdomain::where('domain_id', $domain->id)->where('status', 'failed')->count();
            $target = $domain->subdomain_default_target;
            $checks[] = $this->check('Domain service', $failed ? 'warn' : 'ok',
                "ON. {$active} active name(s)".($failed ? ", {$failed} failed (open them to retry)" : '').'. '
                .'New names point to '.implode(' ', \App\Services\Subdomains\SubdomainService::defaultTarget($domain)).($target ? '.' : ' (automatic default; set your own in Settings).'));
        } else {
            $checks[] = $this->check('Domain service', 'info', 'OFF. Turn it on in Settings to sell names under this domain.');
        }

        // 4. Mail
        if ($caps?->mail_enabled) {
            $md = $domain->mailDomain;
            if (! $md || $md->provider?->driver !== 'local_mail') {
                $checks[] = $this->check('Mail', 'fail', 'Mail is ON but not attached to the built-in mail server. Click “Run mail setup again”.');
            } elseif ($md->routing_status !== 'active') {
                $checks[] = $this->check('Mail', $md->routing_status === 'failed' ? 'fail' : 'warn', 'Cloudflare mail setup: '.$md->routing_status.($md->routing_error ? ' — '.$md->routing_error : '').'.');
            } else {
                $checks[] = $this->check('Mail', 'ok', 'Cloudflare Email Routing sends every address of this domain to the built-in mail server.');
            }
            if ($client && $zone) {
                try {
                    $routing = $client->getEmailRouting($zone->zone_id);
                    $catchAll = $client->getCatchAll($zone->zone_id);
                    $worker = collect($catchAll['actions'] ?? [])->firstWhere('type', 'worker')['value'][0] ?? null;
                    $ok = ($routing['enabled'] ?? false) && $worker === BuiltInMail::workerName() && ($catchAll['enabled'] ?? false);
                    $checks[] = $this->check('Email Routing (live)', $ok ? 'ok' : 'fail', $ok
                        ? 'Enabled; catch-all goes to the “'.$worker.'” Worker.'
                        : 'Email Routing '.(($routing['enabled'] ?? false) ? 'is on' : 'is OFF').', catch-all '.($worker ? 'goes to “'.$worker.'”' : 'is not sent to the Worker').'. Click “Run mail setup again”.');
                } catch (ProviderException $e) {
                    $checks[] = $this->check('Email Routing (live)', 'fail', $e->safeMessage);
                }
            }
            $mx = $this->resolver->lookup($domain->name, 'MX');
            $cfMx = collect($mx)->contains(fn ($r) => str_contains($r, 'mx.cloudflare.net'));
            $checks[] = $this->check('MX records', $cfMx ? 'ok' : ($mx ? 'fail' : 'warn'), $cfMx
                ? 'Mail for this domain goes to Cloudflare: '.implode(', ', $mx).'.'
                : ($mx ? 'MX points elsewhere ('.implode(', ', $mx).'): mail will not reach the built-in server.' : 'No MX record visible yet (normal right after setup, or while nameservers are pending).'));

            $url = BuiltInMail::inboundUrl();
            $kv = $zone?->connection?->settings['mail_kv_namespace'] ?? null;
            $kvError = $zone?->connection?->settings['mail_kv_error'] ?? null;
            if (BuiltInMail::isPublicUrl($url)) {
                $checks[] = $this->check('Inbound delivery', 'ok', 'Push: Cloudflare delivers mail straight to '.$url.($kv ? ' (stored in Cloudflare and fetched if the site is down).' : '.'));
            } elseif ($testZone) {
                $checks[] = $this->check('Inbound delivery', 'info', 'Test mode: incoming mail is simulated. In real mode, mail is stored in Cloudflare and fetched by this app every minute, so a public address is not required.');
            } elseif ($kv) {
                $checks[] = $this->check('Inbound delivery', 'ok', 'Pull: this site ('.parse_url($url, PHP_URL_HOST).') is not public, so Cloudflare stores each message and this app fetches it every minute and when a mailbox is opened.');
            } else {
                $checks[] = $this->check('Inbound delivery', 'fail', 'This site ('.$url.') cannot be reached by Cloudflare, and pull mode is not set up'.($kvError ? ': '.$kvError : '').'. Fix: add the API token permission Account → Workers KV Storage → Edit and click “Run mail setup again” (works on a local PC), or set your public https address on Admin → Mail server.');
            }
        } else {
            $checks[] = $this->check('Mail', 'info', 'OFF. Turn it on in Settings to sell email accounts on this domain.');
        }

        $result = [
            'at' => now()->toIso8601String(),
            'checks' => $checks,
            'summary' => collect($checks)->contains('status', 'fail') ? 'fail' : (collect($checks)->contains('status', 'warn') ? 'warn' : 'ok'),
        ];
        Cache::put(self::key($domain), $result, now()->addDay());

        return $result;
    }

    private function check(string $label, string $status, string $detail): array
    {
        return compact('label', 'status', 'detail');
    }

    private static function key(Domain $domain): string
    {
        return 'domain-health:'.$domain->id;
    }
}
