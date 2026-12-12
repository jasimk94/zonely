<?php

namespace App\Services\Mail;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Jobs\MailboxProviderAction;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Plans\EntitlementService;
use App\Services\Subdomains\LabelValidator;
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
    public function create(User $user, Domain $domain, string $localPart, string $type = 'mailbox', ?string $forwardTo = null): array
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
        $address = $localPart.'@'.$domain->name;
        if ($forwardTo && strtolower($forwardTo) === $address) {
            throw ServiceException::make('invalid_forward_to', 'An address cannot forward to itself.', 'forward_to');
        }

        $password = $type === 'mailbox' ? $this->generatePassword() : null;

        $mailbox = DB::transaction(function () use ($user, $domain, $localPart, $address, $type, $forwardTo) {
            Domain::whereKey($domain->id)->lockForUpdate()->first();
            $domain->refresh()->load(['capabilities', 'mailDomain.provider']);
            $this->eligibility->assertCanCreateMail($user, $domain, $type);

            if (Mailbox::withTrashed()->where('address', $address)->exists()) {
                throw ServiceException::make('address_taken', "{$address} is already taken.", 'local_part', 409);
            }

            $quota = (int) $this->entitlements->feature($user, 'mailbox.storage_mb');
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
            ]);
            $this->audit->log('mailbox.created', $mailbox, ['address' => $address, 'type' => $type], $user);

            return $mailbox;
        });

        MailboxProviderAction::dispatch($mailbox->id, 'create', $password)->afterCommit();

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
            MailboxProviderAction::dispatch($mailbox->id, 'suspend');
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
            MailboxProviderAction::dispatch($mailbox->id, 'resume');
        }
    }

    public function delete(User $actor, Mailbox $mailbox): void
    {
        if ($mailbox->status === 'deleting') {
            return;
        }
        $mailbox->update(['status' => 'deleting']);
        $this->audit->log('mailbox.delete_requested', $mailbox, ['address' => $mailbox->address], $actor);
        MailboxProviderAction::dispatch($mailbox->id, 'delete');
    }

    /** Returns the new one-time password. */
    public function resetPassword(User $actor, Mailbox $mailbox): string
    {
        if ($mailbox->type !== 'mailbox' || $mailbox->status !== 'active') {
            throw ServiceException::make('not_resettable', 'The password can only be reset on an active mailbox.', 'general', 409);
        }
        $password = $this->generatePassword();
        MailboxProviderAction::dispatch($mailbox->id, 'reset_password', $password);
        $this->audit->log('mailbox.password_reset', $mailbox, [], $actor);

        return $password;
    }

    public function syncUsage(Mailbox $mailbox): void
    {
        if ($mailbox->type !== 'mailbox' || ! $mailbox->provider_mailbox_id) {
            return;
        }
        MailboxProviderAction::dispatch($mailbox->id, 'sync_usage');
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
