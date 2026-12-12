<?php

namespace App\Services\TemporaryMail;

use App\Models\EmailMessage;
use App\Models\MailProviderProfile;
use App\Models\TempInbox;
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
}
