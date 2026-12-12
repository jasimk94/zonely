<?php

namespace App\Services\MailProviders;

use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Models\TempInbox;

/**
 * Platform inbound processing for temporary (receive-only) mail. Messages arrive through the
 * signed inbound webhook (POST /api/v1/inbound/mail/{profile}) from an inbound email processing
 * service or an MTA pipe. Full mailboxes are NOT supported by this driver.
 */
class LocalInboundProvider extends AbstractMailProvider
{
    public function capabilities(): array
    {
        return array_values(array_intersect(parent::capabilities(), ['temp_mail']));
    }

    public function registerDomain(MailDomain $mailDomain): ?string
    {
        return 'local:'.$mailDomain->domain->name;
    }

    public function createTempInbox(TempInbox $inbox): void
    {
        // Catch-all routing: nothing to provision per address.
    }

    public function createMailbox(Mailbox $mailbox, string $password): string
    {
        $this->unsupported('mailboxes');
    }

    public function createForwarding(Mailbox $mailbox): string
    {
        $this->unsupported('forwarding');
    }

    public function suspendMailbox(Mailbox $mailbox): void
    {
        $this->unsupported('mailboxes');
    }

    public function resumeMailbox(Mailbox $mailbox): void
    {
        $this->unsupported('mailboxes');
    }

    public function deleteMailbox(Mailbox $mailbox): void {}

    public function resetPassword(Mailbox $mailbox, string $password): void
    {
        $this->unsupported('mailboxes');
    }

    public function getUsageMb(Mailbox $mailbox): int
    {
        return 0;
    }

    public function setQuota(Mailbox $mailbox, int $quotaMb): void {}
}
