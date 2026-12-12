<?php

namespace App\Services\MailProviders;

use App\Exceptions\ProviderException;
use App\Models\MailDomain;
use App\Models\MailProviderProfile;
use App\Models\Mailbox;
use App\Models\TempInbox;
use App\Services\Dns\DnsRecordData;

abstract class AbstractMailProvider implements MailProviderInterface
{
    public function __construct(protected MailProviderProfile $profile) {}

    public function capabilities(): array
    {
        return $this->profile->capabilities ?? [];
    }

    /**
     * Admin enters the provider's exact records on the profile. Only {domain} is substituted.
     */
    public function requiredDnsRecords(MailDomain $mailDomain): array
    {
        $domain = $mailDomain->domain->name;
        $out = [];
        foreach ($this->profile->dns_records ?? [] as $r) {
            if (empty($r['type']) || ! isset($r['content'])) {
                continue;
            }
            $name = str_replace('{domain}', $domain, $r['name'] ?? '{domain}');
            if ($name === '@') {
                $name = $domain;
            } elseif (! str_ends_with($name, $domain)) {
                $name = $name.'.'.$domain;
            }
            $out[] = [
                'purpose' => $r['purpose'] ?? $this->guessPurpose($r),
                'record' => new DnsRecordData(
                    strtoupper($r['type']),
                    strtolower($name),
                    str_replace('{domain}', $domain, (string) $r['content']),
                    (int) ($r['ttl'] ?? 1),
                    false,
                    isset($r['priority']) && $r['priority'] !== '' ? (int) $r['priority'] : null,
                ),
            ];
        }

        return $out;
    }

    public function createTempInbox(TempInbox $inbox): void
    {
        $this->unsupported('temp_mail');
    }

    public function deleteTempInbox(TempInbox $inbox): void {}

    public function connectionDetails(Mailbox $mailbox): array
    {
        $s = $this->profile->settings ?? [];

        return array_filter([
            'username' => $mailbox->address,
            'imap_host' => $s['imap_host'] ?? null,
            'imap_port' => $s['imap_port'] ?? null,
            'imap_security' => $s['imap_security'] ?? null,
            'pop_host' => $s['pop_host'] ?? null,
            'pop_port' => $s['pop_port'] ?? null,
            'smtp_host' => $s['smtp_host'] ?? null,
            'smtp_port' => $s['smtp_port'] ?? null,
            'smtp_security' => $s['smtp_security'] ?? null,
            'webmail_url' => $s['webmail_url'] ?? null,
        ]);
    }

    protected function unsupported(string $capability): never
    {
        throw new ProviderException('mail', "This mail provider does not support {$capability}.", false);
    }

    private function guessPurpose(array $r): string
    {
        $type = strtoupper($r['type']);
        $name = strtolower($r['name'] ?? '');
        $content = strtolower((string) $r['content']);

        return match (true) {
            $type === 'MX' => 'mail_mx',
            str_contains($name, '_domainkey') => 'mail_dkim',
            str_starts_with($name, '_dmarc') => 'mail_dmarc',
            $type === 'TXT' && str_starts_with($content, 'v=spf1') => 'mail_spf',
            str_contains($content, 'verif') => 'mail_verification',
            default => 'mail_other',
        };
    }
}
