<?php

namespace App\Services\Mail;

use App\Jobs\SetupMailRouting;
use App\Models\Domain;
use App\Models\MailDomain;
use App\Models\MailProviderProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\Background;
use Illuminate\Support\Str;

/**
 * The built-in mail server (Admin → Mail server). It is the only mail system: every email account
 * lives in this application and is read through the built-in webmail.
 *
 *  - Incoming: Cloudflare Email Routing (catch-all) → Cloudflare Worker → inbox, either pushed to a
 *    signed webhook (public https site) or stored in Workers KV and pulled by this app (any site,
 *    including a local PC).
 *    Turning on Mail for a domain sets all of this up automatically through the Cloudflare API.
 *  - Outgoing: the admin SMTP server (Admin → SMTP server).
 */
class BuiltInMail
{
    public const KEY = 'mail_server';

    public const DEFAULT_WORKER = 'zonely-mail';

    public static function settings(): array
    {
        return (array) Setting::get(self::KEY, []);
    }

    public static function saveSettings(array $values): void
    {
        Setting::put(self::KEY, array_merge(self::settings(), $values));
    }

    /** Storage per email account, in MB. */
    public static function storageMb(): int
    {
        return max(50, (int) (self::settings()['storage_mb'] ?? 1024));
    }

    /** Name of the Cloudflare Worker that receives the mail. */
    public static function workerName(): string
    {
        $name = (string) (self::settings()['worker_name'] ?? '');

        return preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $name) ? $name : self::DEFAULT_WORKER;
    }

    /** The single built-in profile, created on first use with a random inbound signing secret. */
    public static function profile(): MailProviderProfile
    {
        $profile = MailProviderProfile::where('driver', 'local_mail')->orderBy('id')->first();
        if (! $profile) {
            $profile = MailProviderProfile::create([
                'name' => 'Built-in mail server',
                'driver' => 'local_mail',
                'credentials' => ['inbound_secret' => Str::random(48)],
                'settings' => [],
                'dns_records' => [],
                'capabilities' => ['mailbox', 'forwarding', 'temp_mail'],
                'is_active' => true,
            ]);
        }
        $creds = (array) $profile->credentials;
        if (empty($creds['inbound_secret'])) {
            $profile->update(['credentials' => $creds + ['inbound_secret' => Str::random(48)]]);
        }
        // MX belongs to Cloudflare Email Routing: never publish an MX of our own (older demo data had one).
        $records = (array) $profile->dns_records;
        $clean = array_values(array_filter($records, fn ($r) => strtoupper((string) ($r['type'] ?? '')) !== 'MX'));
        if (count($clean) !== count($records)) {
            $profile->update(['dns_records' => $clean]);
        }
        if (! $profile->is_active) {
            $profile->update(['is_active' => true]);
        }

        return $profile;
    }

    public static function inboundSecret(): string
    {
        return (string) self::profile()->credentials['inbound_secret'];
    }

    public const KV_TITLE = 'zonely-mail-queue';

    /**
     * Address the Worker posts mail to. The admin can set the public site address on the Mail server
     * page (useful when APP_URL is localhost); otherwise APP_URL is used.
     */
    public static function inboundUrl(): string
    {
        $url = route('api.v1.inbound.raw', self::profile());
        $public = rtrim((string) (self::settings()['public_url'] ?? ''), '/');
        if ($public !== '') {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $url = $public.$path;
        }

        return $url;
    }

    /** True when Cloudflare can reach this address over the internet (https and not a private host). */
    public static function isPublicUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! str_starts_with($url, 'https://') || $host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.test') || ! str_contains($host, '.')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return true;
    }

    /** push (Worker posts to the site) or pull (Worker stores in Cloudflare, the app fetches). */
    public static function deliveryMode(): string
    {
        return self::isPublicUrl(self::inboundUrl()) ? 'push' : 'pull';
    }

    /**
     * Pull mode: fetch messages the Worker stored in Workers KV and deliver them to the inboxes.
     * Also runs in push mode, to pick up anything stored while the site was unreachable.
     * Returns the number of messages delivered.
     */
    public static function pull(int $max = 200): int
    {
        if (config('services.cloudflare.driver') === 'fake') {
            return 0;
        }
        $delivered = 0;
        $raw = app(RawInboundMail::class);
        $profile = self::profile();
        $seen = [];
        foreach (\App\Models\CloudflareConnection::where('status', '!=', 'disabled')->get() as $connection) {
            $ns = $connection->settings['mail_kv_namespace'] ?? null;
            if (! $ns || ! $connection->account_id || isset($seen[$connection->account_id.$ns])) {
                continue;
            }
            $seen[$connection->account_id.$ns] = true;
            $client = new \App\Services\Cloudflare\CloudflareClient($connection->api_token, $connection->account_id);
            try {
                foreach ($client->listKvKeys($connection->account_id, $ns, 'msg:', 100) as $key) {
                    if ($delivered >= $max) {
                        break 2;
                    }
                    $body = $client->getKvValue($connection->account_id, $ns, $key['name']);
                    if ($body !== null && $body !== '') {
                        $to = array_filter([(string) ($key['metadata']['to'] ?? '')]);
                        $raw->deliver($body, $to, $profile);
                        $delivered++;
                    }
                    $client->deleteKvValue($connection->account_id, $ns, $key['name']);
                }
                if ($connection->settings['mail_pull_error'] ?? null) {
                    $connection->update(['settings' => array_merge((array) $connection->settings, ['mail_pull_error' => null])]);
                }
            } catch (\App\Exceptions\ProviderException $e) {
                $connection->update(['settings' => array_merge((array) $connection->settings, ['mail_pull_error' => $e->safeMessage])]);
            }
        }
        \Illuminate\Support\Facades\Cache::put('mail:last_pull', now()->timestamp, 86400);

        return $delivered;
    }

    /** Pull now, at most once every 20 seconds (used when a mailbox is opened). */
    public static function pullSoon(): void
    {
        if (config('services.cloudflare.driver') !== 'fake' && \Illuminate\Support\Facades\Cache::add('mail:pull-throttle', 1, 20)) {
            rescue(fn () => self::pull(50), null, true);
        }
    }

    /**
     * Mail switched on for a domain: attach the built-in server and set up Cloudflare automatically.
     * Safe to call again (e.g. "Run mail setup again").
     */
    public static function enableForDomain(Domain $domain, ?User $actor = null): MailDomain
    {
        $profile = self::profile();
        $domain->loadMissing('mailDomain');
        $mailDomain = $domain->mailDomain;
        if (! $mailDomain || $mailDomain->mail_provider_profile_id !== $profile->id || $mailDomain->status !== 'active') {
            $actor ??= User::where('role', 'super_admin')->orderBy('id')->first();
            // Records are published by the routing job, so do not queue them twice.
            $mailDomain = app(MailDomainService::class)->configure($domain, $profile, $actor, false);
        }
        $mailDomain->update(['routing_status' => 'pending', 'routing_error' => null]);
        Background::dispatch(new SetupMailRouting($mailDomain->id));

        return $mailDomain;
    }
}
