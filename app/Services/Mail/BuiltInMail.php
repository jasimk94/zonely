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
 *  - Incoming: Cloudflare Email Routing (catch-all) → Cloudflare Worker → signed webhook → inbox.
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
        if (! $profile->is_active) {
            $profile->update(['is_active' => true]);
        }

        return $profile;
    }

    public static function inboundSecret(): string
    {
        return (string) self::profile()->credentials['inbound_secret'];
    }

    public static function inboundUrl(): string
    {
        return route('api.v1.inbound.raw', self::profile());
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
