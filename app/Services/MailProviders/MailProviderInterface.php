<?php

namespace App\Services\MailProviders;

use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Models\TempInbox;
use App\Services\Dns\DnsRecordData;

/**
 * Replaceable mail-provider adapter (spec §6.5). Customer-facing business logic depends only on
 * this contract, so a managed host, a self-hosted stack or an inbound-processing provider can be
 * swapped without changing the Mail module.
 *
 * Cloudflare DNS publishing is a separate step: a successful DNS record does not mean a mailbox exists.
 */
interface MailProviderInterface
{
    /** @return string[] subset of temp_mail, mailbox, forwarding */
    public function capabilities(): array;

    /**
     * Exact DNS records the provider requires for a domain (MX, SPF, DKIM, DMARC, verification...).
     * Values must come from the provider/profile; never invented generically.
     *
     * @return array<int, array{record: DnsRecordData, purpose: string}>
     */
    public function requiredDnsRecords(MailDomain $mailDomain): array;

    /** Register the domain with the provider. Returns the provider's domain id (or null). */
    public function registerDomain(MailDomain $mailDomain): ?string;

    public function createMailbox(Mailbox $mailbox, string $password): string;

    public function createForwarding(Mailbox $mailbox): string;

    public function suspendMailbox(Mailbox $mailbox): void;

    public function resumeMailbox(Mailbox $mailbox): void;

    public function deleteMailbox(Mailbox $mailbox): void;

    public function resetPassword(Mailbox $mailbox, string $password): void;

    /** Storage used in MB. */
    public function getUsageMb(Mailbox $mailbox): int;

    public function setQuota(Mailbox $mailbox, int $quotaMb): void;

    /** Prepare routing for a temporary inbox (no-op for catch-all inbound providers). */
    public function createTempInbox(TempInbox $inbox): void;

    public function deleteTempInbox(TempInbox $inbox): void;

    /** IMAP/SMTP/webmail details shown to the customer. No secrets. */
    public function connectionDetails(Mailbox $mailbox): array;
}
