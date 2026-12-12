<?php

namespace App\Jobs;

use App\Exceptions\ProviderException;
use App\Models\Mailbox;
use App\Services\Audit\AuditLogger;
use App\Services\MailProviders\MailProviderManager;
use App\Services\Notifications\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Executes one mailbox operation at the mail provider. The payload is encrypted in the queue
 * because it can carry a one-time password.
 */
class MailboxProviderAction implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [15, 60, 300];

    public function __construct(public int $mailboxId, public string $action, public ?string $secret = null) {}

    public function handle(MailProviderManager $providers, AuditLogger $audit, Notifier $notifier): void
    {
        $mailbox = Mailbox::with('mailDomain.provider', 'user')->find($this->mailboxId);
        if (! $mailbox) {
            return;
        }
        $provider = $providers->for($mailbox->mailDomain->provider);

        try {
            switch ($this->action) {
                case 'create':
                    if ($mailbox->status !== 'pending') {
                        return;
                    }
                    $id = $mailbox->provider_mailbox_id
                        ?: ($mailbox->type === 'forwarding' ? $provider->createForwarding($mailbox) : $provider->createMailbox($mailbox, (string) $this->secret));
                    $mailbox->update(['provider_mailbox_id' => $id, 'status' => 'active', 'last_error' => null]);
                    $audit->log('mailbox.provisioned', $mailbox, ['provider_id' => $id], $mailbox->user);
                    $notifier->send($mailbox->user, 'mailbox_created', ['address' => $mailbox->address]);
                    break;
                case 'suspend':
                    $provider->suspendMailbox($mailbox);
                    $notifier->send($mailbox->user, 'mailbox_suspended', ['address' => $mailbox->address, 'reason' => (string) $mailbox->last_error]);
                    break;
                case 'resume':
                    $provider->resumeMailbox($mailbox);
                    break;
                case 'reset_password':
                    $provider->resetPassword($mailbox, (string) $this->secret);
                    break;
                case 'sync_usage':
                    $used = $provider->getUsageMb($mailbox);
                    $mailbox->update(['used_mb' => $used, 'usage_synced_at' => now()]);
                    if ($mailbox->quota_mb > 0 && $mailbox->usagePercent() >= 90) {
                        $notifier->send($mailbox->user, 'mailbox_quota', ['address' => $mailbox->address, 'percent' => $mailbox->usagePercent()]);
                    }
                    break;
                case 'delete':
                    $provider->deleteMailbox($mailbox);
                    $audit->log('mailbox.deleted', $mailbox, ['address' => $mailbox->address]);
                    $mailbox->forceDelete();
                    break;
            }
        } catch (ProviderException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $mailbox->update(['last_error' => $e->safeMessage]);
                $this->release($this->backoff[$this->attempts() - 1] ?? 300);

                return;
            }
            $audit->log('mailbox.provider_error', $mailbox, ['action' => $this->action, 'reason' => $e->safeMessage]);
            if ($this->action === 'create') {
                $mailbox->update(['status' => 'failed', 'last_error' => $e->safeMessage]);
            } elseif ($this->action === 'delete') {
                $mailbox->update(['status' => 'failed', 'last_error' => 'Deletion failed: '.$e->safeMessage]);
            } else {
                $mailbox->update(['last_error' => $e->safeMessage]);
            }
        }
    }
}
