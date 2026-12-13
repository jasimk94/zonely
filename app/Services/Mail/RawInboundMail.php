<?php

namespace App\Services\Mail;

use App\Models\Mailbox;
use App\Models\MailProviderProfile;
use App\Models\TempInbox;
use App\Services\TemporaryMail\InboundMailService;
use App\Support\Mime\MimeParser;

/**
 * Delivers one raw RFC 5322 message (from a cPanel pipe or the signed raw-mail webhook used by
 * the Cloudflare Email Worker) to the matching email accounts / temporary inboxes on this platform.
 */
class RawInboundMail
{
    public function __construct(private InboundMailService $inbound) {}

    /**
     * @param  list<string>  $envelope  envelope recipients when known (preferred over headers)
     * @param  MailProviderProfile|null  $only  restrict delivery to addresses served by this profile (webhook)
     * @return array{recipients:int, delivered:int}
     */
    public function deliver(string $raw, array $envelope = [], ?MailProviderProfile $only = null): array
    {
        $parser = new MimeParser;
        $m = $parser->parse($raw);

        $fromHeaders = collect(['envelope-to', 'x-original-to', 'delivered-to'])
            ->flatMap(fn ($h) => $m['headers'][$h] ?? [])
            ->flatMap(fn ($v) => array_column($parser->addresses($v), 'address'));
        $candidates = collect($envelope)->merge($envelope ? [] : $fromHeaders->merge($m['to'])->merge($m['cc']))
            ->map(fn ($a) => strtolower(trim((string) $a)))->filter(fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL))->unique()->take(50)->values();

        $spam = $m['headers']['x-spam-status'][0] ?? ($m['headers']['x-spam-flag'][0] ?? '');
        $payload = [
            'from' => $m['from_address'] ?? 'unknown@invalid', 'from_name' => $m['from_name'], 'subject' => $m['subject'],
            'text' => $m['text'], 'html' => $m['html'], 'message_id' => trim((string) $m['message_id'], '<> ') ?: null,
            'in_reply_to' => $m['in_reply_to'] ? trim($m['in_reply_to'], '<> ') : null,
            'to' => $m['to'], 'cc' => $m['cc'], 'size' => strlen($raw),
            'spam_verdict' => preg_match('/^\s*yes/i', $spam) ? 'spam' : null,
            'headers' => [
                'reply-to' => $m['reply_to'],
                'auto-submitted' => $m['headers']['auto-submitted'][0] ?? null,
                'precedence' => $m['headers']['precedence'][0] ?? null,
                'list-id' => $m['headers']['list-id'][0] ?? null,
            ],
            'attachments' => array_map(fn ($a) => ['filename' => $a['filename'], 'content_type' => $a['content_type'], 'content_base64' => base64_encode($a['content'])], array_slice($m['attachments'], 0, 25)),
        ];

        $delivered = 0;
        foreach ($candidates as $rcpt) {
            $box = Mailbox::with('mailDomain.provider')->where('address', $rcpt)->first();
            $temp = $box ? null : TempInbox::with('mailDomain.provider')->where('address', $rcpt)->first();
            $profile = ($box ?? $temp)?->mailDomain?->provider;
            if (! $profile || ($only && $only->id !== $profile->id)) {
                continue;
            }
            $result = $this->inbound->accept($profile, ['recipient' => $rcpt] + $payload);
            $delivered += in_array($result, ['accepted', 'duplicate'], true) ? 1 : 0;
        }

        return ['recipients' => $candidates->count(), 'delivered' => $delivered];
    }
}
