<?php

namespace App\Services\TemporaryMail;

use App\Jobs\ForwardInboundMail;
use App\Models\EmailMessage;
use App\Models\Mailbox;
use App\Models\MailProviderProfile;
use App\Models\TempInbox;
use App\Services\Webmail\MailStoreService;
use App\Support\Background;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Accepts messages delivered by the inbound email processor for temporary inboxes.
 * Unknown/expired recipients are silently dropped (no address enumeration).
 */
class InboundMailService
{
    public function verifySignature(MailProviderProfile $profile, string $rawBody, ?string $signature, ?string $timestamp): bool
    {
        $secret = $profile->credentials['inbound_secret'] ?? config('platform.inbound_default_secret');
        if (! $secret || ! $signature || ! $timestamp || ! ctype_digit($timestamp)) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > 300) {
            return false; // replay window
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /** @return string accepted|dropped|duplicate|rate_limited|too_large */
    public function accept(MailProviderProfile $profile, array $payload): string
    {
        $cfg = config('platform.temp_mail');
        $recipient = strtolower(trim((string) ($payload['recipient'] ?? '')));

        // Built-in mailboxes / forwarding addresses take precedence over temporary inboxes.
        $mailbox = Mailbox::with('mailDomain.domain.capabilities')->where('address', $recipient)->whereNull('deleted_at')->first();
        if ($mailbox) {
            return $this->acceptForMailbox($profile, $mailbox, $payload);
        }

        $inbox = TempInbox::with('mailDomain.domain.capabilities')->where('address', $recipient)->first();
        if (! $inbox || ! $inbox->isLive() || $inbox->mailDomain->mail_provider_profile_id !== $profile->id) {
            return 'dropped';
        }
        $caps = $inbox->mailDomain->domain->capabilities;
        if (! $caps?->mail_enabled && $caps?->mail_off_policy === 'suspend') {
            return 'dropped';
        }

        $text = (string) ($payload['text'] ?? '');
        $html = (string) ($payload['html'] ?? '');
        $size = (int) ($payload['size'] ?? strlen($text) + strlen($html));
        if ($size > $cfg['max_message_bytes']) {
            return 'too_large';
        }

        $key = 'inbound:'.$inbox->id;
        if (RateLimiter::tooManyAttempts($key, $cfg['inbound_rate_per_inbox_per_minute'])) {
            return 'rate_limited';
        }
        RateLimiter::hit($key, 60);

        $messageId = substr((string) ($payload['message_id'] ?? Str::uuid()), 0, 250);
        if (EmailMessage::where('temp_inbox_id', $inbox->id)->where('message_id', $messageId)->exists()) {
            return 'duplicate';
        }

        $retention = now()->addHours($cfg['message_retention_hours']);
        EmailMessage::create([
            'temp_inbox_id' => $inbox->id,
            'message_id' => $messageId,
            'from_address' => substr((string) ($payload['from'] ?? 'unknown'), 0, 250),
            'from_name' => isset($payload['from_name']) ? substr((string) $payload['from_name'], 0, 250) : null,
            'to_address' => $recipient,
            'subject' => isset($payload['subject']) ? Str::limit((string) $payload['subject'], 250, '') : null,
            'body_text' => Str::limit($text, 200000, ''),
            'body_html' => Str::limit($html, 400000, ''), // sanitized at render time
            'size_bytes' => $size,
            // Attachments are disabled for temporary mail: only a flag is kept, content is discarded.
            'has_attachments' => ! empty($payload['attachments_count']),
            'headers' => array_intersect_key((array) ($payload['headers'] ?? []), array_flip(['date', 'reply-to', 'x-spam-status', 'authentication-results'])),
            'spam_verdict' => $payload['spam_verdict'] ?? null,
            'received_at' => now(),
            'expires_at' => $inbox->expires_at->lt($retention) ? $inbox->expires_at : $retention,
        ]);

        return 'accepted';
    }

    private function acceptForMailbox(MailProviderProfile $profile, Mailbox $mailbox, array $payload): string
    {
        if ($mailbox->mailDomain?->mail_provider_profile_id !== $profile->id || $mailbox->status !== 'active') {
            return 'dropped';
        }
        $caps = $mailbox->mailDomain->domain->capabilities;
        if (! $caps?->mail_enabled && $caps?->mail_off_policy === 'suspend') {
            return 'dropped';
        }
        $key = 'inbound-mailbox:'.$mailbox->id;
        if (RateLimiter::tooManyAttempts($key, 120)) {
            return 'rate_limited';
        }
        RateLimiter::hit($key, 60);

        $attachments = [];
        $total = 0;
        foreach (array_slice((array) ($payload['attachments'] ?? []), 0, 25) as $a) {
            $content = base64_decode((string) ($a['content_base64'] ?? ''), true);
            if ($content === false) {
                continue;
            }
            $total += strlen($content);
            if ($total > MailStoreService::MAX_ATTACHMENT_BYTES) {
                return 'too_large';
            }
            $attachments[] = ['filename' => (string) ($a['filename'] ?? 'attachment'), 'mime' => (string) ($a['content_type'] ?? 'application/octet-stream'), 'content' => $content];
        }
        $message = [
            'from_address' => (string) ($payload['from'] ?? 'unknown@invalid'), 'from_name' => $payload['from_name'] ?? null,
            'to' => (array) ($payload['to'] ?? [$mailbox->address]), 'cc' => (array) ($payload['cc'] ?? []),
            'reply_to' => $payload['headers']['reply-to'] ?? null, 'subject' => $payload['subject'] ?? null,
            'text' => (string) ($payload['text'] ?? ''), 'html' => (string) ($payload['html'] ?? ''),
            'message_id' => $payload['message_id'] ?? null, 'in_reply_to' => $payload['in_reply_to'] ?? null,
            'attachments' => $attachments, 'spam' => in_array(strtolower((string) ($payload['spam_verdict'] ?? '')), ['spam', 'yes', 'true'], true),
            'auto_submitted' => ! empty($payload['headers']['auto-submitted']) && strtolower((string) $payload['headers']['auto-submitted']) !== 'no',
        ];

        if ($mailbox->type === 'forwarding') {
            $dest = strtolower((string) $mailbox->forward_to);
            $local = Mailbox::where('address', $dest)->where('type', 'mailbox')->where('status', 'active')->first();
            if ($local) {
                return app(MailStoreService::class)->deliver($local, $message) ? 'accepted' : 'mailbox_full';
            }
            Background::dispatch(new ForwardInboundMail($mailbox->address, $dest, $message));

            return 'accepted';
        }

        return app(MailStoreService::class)->deliver($mailbox, $message) ? 'accepted' : 'mailbox_full';
    }
}
