<?php

namespace App\Services\TemporaryMail;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Models\Domain;
use App\Models\TempInbox;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Mail\MailboxService;
use App\Services\MailProviders\MailProviderManager;
use App\Services\Plans\EntitlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Disposable, receive-only inboxes (spec §6.3) with per-IP, per-account and per-domain limits.
 */
class TempInboxService
{
    private const WORDS = ['amber', 'brisk', 'cedar', 'delta', 'ember', 'fable', 'glade', 'harbor', 'iris', 'jade', 'kite', 'lumen',
        'maple', 'nova', 'opal', 'pine', 'quartz', 'river', 'sable', 'tidal', 'umber', 'vivid', 'willow', 'zephyr'];

    public function __construct(
        private DomainEligibilityService $eligibility,
        private EntitlementService $entitlements,
        private MailboxService $mailboxes,
        private MailProviderManager $providers,
        private AuditLogger $audit,
    ) {}

    public function create(?User $user, Domain $domain, string $ip, ?string $sessionId = null, ?string $localPart = null): TempInbox
    {
        $cfg = config('platform.temp_mail');

        $this->hit('temp-mail-ip:'.$ip, $cfg['create_per_ip_per_hour'], 3600, 'Too many temporary inboxes from your network. Try again later.');
        $this->hit('temp-mail-domain:'.$domain->id, $cfg['create_per_domain_per_minute'], 60, 'This domain is busy. Try again in a minute.');

        if ($user) {
            $this->hit('temp-mail-user:'.$user->id, $cfg['create_per_account_per_hour'], 3600, 'You are creating inboxes too quickly. Try again later.');
            $this->eligibility->assertCanCreateMail($user, $domain, 'temp_mail');
            $lifetime = max(1, (int) $this->entitlements->feature($user, 'temp_mail.lifetime_hours'));
        } else {
            if (! $cfg['guest_enabled']) {
                throw ServiceException::make('guest_disabled', 'Sign in to create a temporary inbox.', 'general', 403);
            }
            $this->eligibility->assertGuestTempMail($domain);
            $active = TempInbox::whereNull('user_id')->where('created_ip', $ip)->where('status', 'active')->where('expires_at', '>', now())->count();
            if ($active >= $cfg['guest_max_per_ip']) {
                throw ServiceException::make('rate_limited', 'You already have the maximum number of active temporary inboxes.', 'general', 429);
            }
            $lifetime = (int) $cfg['guest_lifetime_hours'];
        }

        $local = $localPart !== null && $localPart !== '' ? $this->mailboxes->validateLocalPart($localPart) : $this->randomLocalPart();

        return DB::transaction(function () use ($user, $domain, $ip, $sessionId, $local, $lifetime) {
            $address = $local.'@'.$domain->name;
            for ($i = 0; TempInbox::where('address', $address)->exists() || \App\Models\Mailbox::withTrashed()->where('address', $address)->exists(); $i++) {
                if ($i > 5) {
                    throw ServiceException::make('address_taken', 'That address is taken. Try another name.', 'local_part', 409);
                }
                $address = $this->randomLocalPart().'@'.$domain->name;
            }

            $inbox = TempInbox::create([
                'mail_domain_id' => $domain->mailDomain->id,
                'user_id' => $user?->id,
                'tenant_id' => $user?->tenant_id,
                'session_id' => $user ? null : $sessionId,
                'address' => $address,
                'access_token' => Str::random(48),
                'created_ip' => $ip,
                'status' => 'active',
                'expires_at' => now()->addHours($lifetime),
            ]);

            try {
                $this->providers->for($domain->mailDomain->provider)->createTempInbox($inbox);
            } catch (ProviderException $e) {
                throw ServiceException::make('mail_provider_unavailable', $e->safeMessage, 'general', 503);
            }

            $this->audit->log('temp_inbox.created', $inbox, ['address' => $address, 'guest' => $user === null], $user);

            return $inbox;
        });
    }

    public function extend(User $user, TempInbox $inbox): TempInbox
    {
        if (! $inbox->isLive()) {
            throw ServiceException::make('inbox_expired', 'This inbox has expired.', 'general', 409);
        }
        $lifetime = max(1, (int) $this->entitlements->feature($user, 'temp_mail.lifetime_hours'));
        $inbox->update(['expires_at' => now()->addHours($lifetime)]);

        return $inbox;
    }

    public function delete(?User $actor, TempInbox $inbox): void
    {
        $inbox->messages()->delete();
        $inbox->update(['status' => 'expired', 'expires_at' => now()]);
        $this->audit->log('temp_inbox.deleted', $inbox, ['address' => $inbox->address], $actor);
    }

    /** Scheduled cleanup: expire inboxes, delete their messages, purge old rows. */
    public function cleanup(): array
    {
        $expired = TempInbox::where('status', 'active')->where('expires_at', '<=', now())->pluck('id');
        TempInbox::whereIn('id', $expired)->update(['status' => 'expired']);
        $messages = \App\Models\EmailMessage::whereIn('temp_inbox_id', $expired)->delete();
        $messages += \App\Models\EmailMessage::whereNotNull('temp_inbox_id')->where('expires_at', '<=', now())->delete();
        $purged = TempInbox::whereIn('status', ['expired'])
            ->where('expires_at', '<=', now()->subDays(config('platform.temp_mail.purge_expired_after_days')))->delete();

        return ['expired' => $expired->count(), 'messages_deleted' => $messages, 'purged' => $purged];
    }

    private function randomLocalPart(): string
    {
        return self::WORDS[array_rand(self::WORDS)].'.'.self::WORDS[array_rand(self::WORDS)].random_int(100, 9999);
    }

    private function hit(string $key, int $max, int $decay, string $message): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ServiceException::make('rate_limited', $message, 'general', 429);
        }
        RateLimiter::hit($key, $decay);
    }
}
