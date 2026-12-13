<?php

namespace App\Services\Mail;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Jobs\MailboxProviderAction;
use App\Jobs\SetupMailRouting;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Notifications\Notifier;
use App\Services\Plans\EntitlementService;
use App\Services\Subdomains\LabelValidator;
use App\Services\Wallet\WalletService;
use App\Support\Background;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Custom-domain mailboxes and forwarding addresses (spec §6.2, §6.4). Provisioning is done by the
 * selected mail provider through a queued, encrypted job; passwords are never stored by the platform.
 */
class MailboxService
{
    public function __construct(
        private DomainEligibilityService $eligibility,
        private EntitlementService $entitlements,
        private LabelValidator $labels,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{0: Mailbox, 1: ?string} the mailbox and the one-time password (mailboxes only)
     */
    public function create(User $user, Domain $domain, string $localPart, string $type = 'mailbox', ?string $forwardTo = null, ?string $password = null, int $years = 1, ?string $displayName = null): array
    {
        if (! in_array($type, ['mailbox', 'forwarding'], true)) {
            throw ServiceException::make('invalid_product', 'Choose mailbox or forwarding.', 'type');
        }
        $localPart = $this->validateLocalPart($localPart);
        if ($type === 'forwarding') {
            if (! $forwardTo || ! filter_var($forwardTo, FILTER_VALIDATE_EMAIL)) {
                throw ServiceException::make('invalid_forward_to', 'Enter a valid destination email address.', 'forward_to');
            }
        }
        // Email accounts live only on the built-in mail server: move a Mail-enabled domain that still
        // uses another (older) provider profile onto it first.
        $domain->loadMissing(['capabilities', 'mailDomain.provider']);
        if ($domain->capabilities?->mail_enabled && $domain->mailDomain?->provider?->driver !== 'local_mail') {
            BuiltInMail::enableForDomain($domain);
            $domain->unsetRelation('mailDomain');
        }
        $address = $localPart.'@'.$domain->name;
        if ($forwardTo && strtolower($forwardTo) === $address) {
            throw ServiceException::make('invalid_forward_to', 'An address cannot forward to itself.', 'forward_to');
        }

        if ($years < 1 || $years > 5) {
            throw ServiceException::make('invalid_term', 'Choose a period between 1 and 5 years.', 'years');
        }
        $password = $type === 'mailbox' ? ($password ?: $this->generatePassword()) : null;

        $mailbox = DB::transaction(function () use ($user, $domain, $localPart, $address, $type, $forwardTo, $years, $displayName) {
            Domain::whereKey($domain->id)->lockForUpdate()->first();
            $domain->refresh()->load(['capabilities', 'mailDomain.provider']);
            $this->eligibility->assertCanCreateMail($user, $domain, $type);

            if (Mailbox::withTrashed()->where('address', $address)->exists()) {
                throw ServiceException::make('address_taken', "{$address} is already taken.", 'local_part', 409);
            }

            $quota = BuiltInMail::storageMb(); // set in Admin → Mail server
            $mailbox = Mailbox::create([
                'mail_domain_id' => $domain->mailDomain->id,
                'user_id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'type' => $type,
                'local_part' => $localPart,
                'address' => $address,
                'forward_to' => $forwardTo,
                'quota_mb' => $type === 'mailbox' ? max($quota, 0) : 0,
                'status' => 'pending',
                'display_name' => $displayName ? Str::limit($displayName, 120, '') : null,
                'purchased_at' => now(),
                'expires_at' => now()->addYears($years),
                'auto_renew' => true,
            ]);
            $price = Money::mul(self::yearlyPrice($domain), $years);
            if (Money::compare($price, '0') > 0) {
                app(WalletService::class)->debit($user, $price, "Email account: {$address} ({$years} ".Str::plural('year', $years).')', 'mail_create', $mailbox, 'mail_create:'.$mailbox->id);
            }
            $mailbox->update(['price_paid' => $price]);
            $this->audit->log('mailbox.created', $mailbox, ['address' => $address, 'type' => $type], $user);

            return $mailbox;
        });

        // The built-in mail server makes no network calls: provision at once so the account can
        // send and receive immediately. External providers are provisioned on the queue.
        if ($mailbox->loadMissing('mailDomain.provider')->mailDomain?->provider?->driver === 'local_mail') {
            MailboxProviderAction::dispatchSync($mailbox->id, 'create', $password);
        } else {
            Background::dispatch(new MailboxProviderAction($mailbox->id, 'create', $password), true);
        }

        // Make sure Cloudflare routes this domain's mail to the built-in server.
        $mailDomain = $mailbox->mailDomain;
        if ($mailDomain && $mailDomain->routing_status !== 'active' && $mailDomain->provider?->driver === 'local_mail') {
            Background::dispatch(new SetupMailRouting($mailDomain->id), true);
        }

        return [$mailbox->refresh(), $password];
    }

    public function suspend(User $actor, Mailbox $mailbox, string $reason = ''): void
    {
        if ($mailbox->status === 'suspended') {
            return;
        }
        $mailbox->update(['status' => 'suspended', 'last_error' => $reason ?: null]);
        $this->audit->log('mailbox.suspended', $mailbox, ['reason' => $reason], $actor);
        if ($mailbox->provider_mailbox_id) {
            Background::dispatch(new MailboxProviderAction($mailbox->id, 'suspend'));
        }
    }

    public function resume(User $actor, Mailbox $mailbox): void
    {
        if (! in_array($mailbox->status, ['suspended', 'read_only'], true)) {
            throw ServiceException::make('not_suspended', 'Only suspended or read-only mailboxes can be resumed.', 'general', 409);
        }
        $domain = $mailbox->mailDomain->domain;
        if (! $actor->isStaff() && ! $domain->mailEnabled()) {
            throw ServiceException::make('service_disabled', 'Mail service is disabled for this domain.', 'general', 403);
        }
        $wasSuspended = $mailbox->status === 'suspended';
        $mailbox->update(['status' => 'active', 'last_error' => null]);
        $this->audit->log('mailbox.resumed', $mailbox, [], $actor);
        if ($wasSuspended && $mailbox->provider_mailbox_id) {
            Background::dispatch(new MailboxProviderAction($mailbox->id, 'resume'));
        }
    }

    public function delete(User $actor, Mailbox $mailbox): void
    {
        if ($mailbox->status === 'deleting') {
            return;
        }
        $mailbox->update(['status' => 'deleting']);
        $this->audit->log('mailbox.delete_requested', $mailbox, ['address' => $mailbox->address], $actor);
        Background::dispatch(new MailboxProviderAction($mailbox->id, 'delete'));
    }

    public static function yearlyPrice(Domain $domain): string
    {
        return Money::normalize((string) ($domain->capabilities?->mailbox_price_yearly ?? '0'));
    }

    /** Owner-chosen password (dashboard or webmail settings). */
    public function setPassword(?User $actor, Mailbox $mailbox, string $password): void
    {
        if ($mailbox->type !== 'mailbox' || ! in_array($mailbox->status, ['active', 'read_only'], true)) {
            throw ServiceException::make('not_resettable', 'The password can only be changed on an active email account.', 'general', 409);
        }
        MailboxProviderAction::dispatchSync($mailbox->id, 'reset_password', $password);
        $this->audit->log('mailbox.password_changed', $mailbox, [], $actor);
    }

    public function renew(User $actor, Mailbox $mailbox, int $years, ?string $idempotencyKey = null): Mailbox
    {
        if ($years < 1 || $years > 5) {
            throw ServiceException::make('invalid_term', 'Choose a renewal period between 1 and 5 years.', 'years');
        }
        if (in_array($mailbox->status, ['deleting', 'failed', 'pending'], true)) {
            throw ServiceException::make('not_renewable', 'This email account cannot be renewed in its current state.', 'general', 409);
        }
        $domain = $mailbox->mailDomain->domain()->with('capabilities')->first();
        if (! $actor->isStaff() && ! $domain->mailEnabled()) {
            throw ServiceException::make('service_disabled', 'Mail service is disabled for this domain, so it cannot be renewed right now.', 'general', 403);
        }

        return DB::transaction(function () use ($actor, $mailbox, $years, $domain, $idempotencyKey) {
            $mailbox = Mailbox::whereKey($mailbox->id)->lockForUpdate()->first();
            $base = $mailbox->expires_at && $mailbox->expires_at->isFuture() ? $mailbox->expires_at->copy() : now();
            $newExpiry = $base->addYears($years);
            if ($newExpiry->gt(now()->addYears(10))) {
                throw ServiceException::make('term_too_long', 'An email account can be renewed up to 10 years ahead.', 'years');
            }
            $price = Money::mul(self::yearlyPrice($domain), $years);
            if (Money::compare($price, '0') > 0) {
                app(WalletService::class)->debit($mailbox->user, $price, "Email account renewal: {$mailbox->address} ({$years} ".Str::plural('year', $years).')', 'mail_renew', $mailbox,
                    $idempotencyKey ? 'mail_renew:'.$mailbox->id.':'.hash('sha256', $idempotencyKey) : null);
            }
            $mailbox->update(['expires_at' => $newExpiry] + ($mailbox->status === 'expired' ? ['status' => 'active', 'last_error' => null] : []));
            $this->audit->log('mailbox.renewed', $mailbox, ['years' => $years, 'price' => $price, 'expires_at' => $newExpiry->toDateString()], $actor);

            return $mailbox;
        });
    }

    /** Scheduled daily: reminders, auto-renew from the wallet, expiry (mail kept, delivery and sign-in stop). */
    public function processExpirations(): array
    {
        $counts = ['reminded' => 0, 'auto_renewed' => 0, 'expired' => 0];
        $notifier = app(Notifier::class);
        Mailbox::with('user')->where('status', 'active')->whereNotNull('expires_at')->whereBetween('expires_at', [now(), now()->addDays(14)])
            ->each(function (Mailbox $m) use (&$counts, $notifier) {
                foreach ([14, 7, 1] as $days) {
                    if ($m->expires_at->lte(now()->addDays($days)) && Cache::add("mail-reminder:{$m->id}:{$days}:".$m->expires_at->toDateString(), 1, now()->addDays(20))) {
                        $notifier->send($m->user, 'mailbox_expiring', ['address' => $m->address, 'expires_at' => $m->expires_at->toDateString()]);
                        $counts['reminded']++;
                        break;
                    }
                }
            });
        Mailbox::with('user', 'mailDomain.domain.capabilities')->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->each(function (Mailbox $m) use (&$counts, $notifier) {
                if ($m->auto_renew) {
                    try {
                        $this->renew($m->user, $m, 1, 'auto:'.$m->expires_at->toDateString());
                        $counts['auto_renewed']++;

                        return;
                    } catch (ServiceException) {
                        // insufficient balance etc. -> expire
                    }
                }
                $m->update(['status' => 'expired', 'last_error' => 'Expired on '.$m->expires_at->toDateString().'. Renew to restore it.']);
                $this->audit->log('mailbox.expired', $m);
                $notifier->send($m->user, 'mailbox_expired', ['address' => $m->address]);
                $counts['expired']++;
            });

        return $counts;
    }

    /** Returns the new one-time password. */
    public function resetPassword(User $actor, Mailbox $mailbox): string
    {
        if ($mailbox->type !== 'mailbox' || $mailbox->status !== 'active') {
            throw ServiceException::make('not_resettable', 'The password can only be reset on an active mailbox.', 'general', 409);
        }
        $password = $this->generatePassword();
        Background::dispatch(new MailboxProviderAction($mailbox->id, 'reset_password', $password));
        $this->audit->log('mailbox.password_reset', $mailbox, [], $actor);

        return $password;
    }

    public function syncUsage(Mailbox $mailbox): void
    {
        if ($mailbox->type !== 'mailbox' || ! $mailbox->provider_mailbox_id) {
            return;
        }
        Background::dispatch(new MailboxProviderAction($mailbox->id, 'sync_usage'));
    }

    public function validateLocalPart(string $input): string
    {
        $local = strtolower(trim($input));
        if ($local === '' || strlen($local) > 64 || ! preg_match('/^[a-z0-9](?:[a-z0-9._+-]{0,62}[a-z0-9])?$/', $local) || str_contains($local, '..')) {
            throw ServiceException::make('invalid_local_part', 'Use letters, numbers, dots, hyphens, underscores or plus signs (max 64 characters).', 'local_part');
        }
        if (in_array($local, config('platform.reserved_local_parts'), true)) {
            throw ServiceException::make('reserved_local_part', "'{$local}' is reserved.", 'local_part');
        }
        $this->labels->assertNotBlocked($local, 'mail');

        return $local;
    }

    private function generatePassword(): string
    {
        return Str::password(20, symbols: false);
    }

    /** Helper for jobs: translate a provider failure into mailbox state. */
    public static function markFailed(Mailbox $mailbox, ProviderException $e): void
    {
        $mailbox->update(['status' => 'failed', 'last_error' => $e->safeMessage]);
    }
}
