<?php

namespace App\Services\MailProviders;

use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\TempInbox;
use Illuminate\Support\Facades\Storage;

/**
 * Built-in mail server profile: mailboxes live in this application's database and are read
 * through the built-in webmail. Incoming mail arrives through the signed inbound webhook
 * (your MTA posts each message); outgoing mail goes through the admin SMTP settings.
 * DNS records (MX/SPF/DKIM/DMARC) are entered by the admin on the profile — never invented.
 */
class LocalMailProvider extends AbstractMailProvider
{
    public function capabilities(): array
    {
        $caps = parent::capabilities();

        return $caps ?: ['mailbox', 'forwarding', 'temp_mail'];
    }

    public function registerDomain(MailDomain $mailDomain): ?string
    {
        return 'local:'.$mailDomain->domain->name;
    }

    public function createTempInbox(TempInbox $inbox): void {}

    public function deleteTempInbox(TempInbox $inbox): void {}

    public function createMailbox(Mailbox $mailbox, string $password): string
    {
        $mailbox->forceFill(['password' => $password])->save(); // hashed by the model cast

        return 'local:'.$mailbox->address;
    }

    public function createForwarding(Mailbox $mailbox): string
    {
        return 'local-forward:'.$mailbox->address;
    }

    public function suspendMailbox(Mailbox $mailbox): void {}

    public function resumeMailbox(Mailbox $mailbox): void {}

    public function deleteMailbox(Mailbox $mailbox): void
    {
        MailAttachment::whereHas('message', fn ($q) => $q->where('mailbox_id', $mailbox->id))->each(function (MailAttachment $a) {
            Storage::disk($a->disk)->delete($a->path);
        });
        $mailbox->mailMessages()->delete();
        $mailbox->labels()->delete();
    }

    public function resetPassword(Mailbox $mailbox, string $password): void
    {
        $mailbox->forceFill(['password' => $password])->save();
    }

    public function getUsageMb(Mailbox $mailbox): int
    {
        $bytes = (int) $mailbox->mailMessages()->sum('size_bytes');

        return (int) ceil($bytes / 1048576);
    }

    public function setQuota(Mailbox $mailbox, int $quotaMb): void {}

    public function connectionDetails(Mailbox $mailbox): array
    {
        return ['webmail' => route('webmail.login'), 'username' => $mailbox->address];
    }
}
