<?php

namespace App\Services\Webmail;

use App\Exceptions\ServiceException;
use App\Jobs\SendOutgoingMail;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Models\MailMessage;
use App\Support\Background;
use App\Support\HtmlSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Built-in mail store used by the webmail:
 *  - deliver(): store an incoming message (from the inbound webhook or another local mailbox),
 *  - send():    store the sent copy, deliver to local recipients directly and queue SMTP delivery for the rest,
 *  - drafts, folders, flags, labels and quota accounting.
 */
class MailStoreService
{
    public const MAX_RECIPIENTS = 50;

    public const MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024; // per message, total

    public const SEND_PER_HOUR = 100;

    /**
     * @param  array{from_address:string,from_name?:?string,to?:array,cc?:array,subject?:?string,text?:?string,html?:?string,message_id?:?string,in_reply_to?:?string,attachments?:array,spam?:bool,auto_submitted?:bool}  $m
     * @return MailMessage|null null when the mailbox is over quota (message refused)
     */
    public function deliver(Mailbox $box, array $m, bool $runAutoReply = true): ?MailMessage
    {
        $attachments = $m['attachments'] ?? [];
        $size = strlen((string) ($m['text'] ?? '')) + strlen((string) ($m['html'] ?? '')) + array_sum(array_map(fn ($a) => strlen($a['content'] ?? ''), $attachments));
        if ($box->quota_mb > 0 && ($this->usedBytes($box) + $size) > $box->quota_mb * 1048576) {
            return null;
        }
        $messageId = $this->cleanId($m['message_id'] ?? null) ?? $this->newMessageId($box);
        if (MailMessage::where('mailbox_id', $box->id)->where('message_id', $messageId)->whereNotIn('folder', ['sent', 'drafts'])->exists()) {
            return MailMessage::where('mailbox_id', $box->id)->where('message_id', $messageId)->first(); // duplicate delivery
        }
        $from = strtolower((string) $m['from_address']);
        $blocked = in_array($from, array_map('strtolower', (array) $box->setting('blocked_senders', [])), true);
        $folder = (! empty($m['spam']) || $blocked) ? 'spam' : 'inbox';

        $msg = DB::transaction(function () use ($box, $m, $messageId, $folder, $size, $attachments) {
            $msg = MailMessage::create([
                'mailbox_id' => $box->id, 'folder' => $folder, 'message_id' => $messageId,
                'in_reply_to' => $this->cleanId($m['in_reply_to'] ?? null),
                'thread_key' => $this->threadKeyFor($box, $m['in_reply_to'] ?? null),
                'from_address' => Str::limit((string) $m['from_address'], 250, ''), 'from_name' => isset($m['from_name']) ? Str::limit((string) $m['from_name'], 250, '') : null,
                'to' => $this->normalizeList($m['to'] ?? []), 'cc' => $this->normalizeList($m['cc'] ?? []),
                'reply_to' => isset($m['reply_to']) ? Str::limit((string) $m['reply_to'], 250, '') : null,
                'subject' => isset($m['subject']) ? Str::limit((string) $m['subject'], 250, '') : null,
                'body_text' => Str::limit((string) ($m['text'] ?? ''), 500000, ''),
                'body_html' => isset($m['html']) && $m['html'] !== '' ? Str::limit((string) $m['html'], 1000000, '') : null, // sanitized at render time
                'snippet' => $this->snippet($m['text'] ?? null, $m['html'] ?? null),
                'size_bytes' => $size, 'has_attachments' => ! empty($attachments), 'received_at' => now(),
            ]);
            foreach ($attachments as $a) {
                $this->storeAttachment($msg, (string) ($a['filename'] ?? 'attachment'), (string) ($a['mime'] ?? 'application/octet-stream'), (string) ($a['content'] ?? ''));
            }

            return $msg;
        });
        $this->refreshUsage($box);

        if ($runAutoReply && $folder === 'inbox' && empty($m['auto_submitted'])) {
            $this->maybeAutoReply($box, $msg);
        }

        return $msg;
    }

    /**
     * @param  array{to:string,cc?:?string,bcc?:?string,subject?:?string,html?:?string,in_reply_to?:?string,forward_of?:?string}  $data
     * @param  UploadedFile[]  $files
     */
    public function send(Mailbox $box, array $data, array $files = [], ?MailMessage $draft = null): MailMessage
    {
        $to = $this->parseAddresses($data['to'] ?? '', 'to');
        $cc = $this->parseAddresses($data['cc'] ?? '', 'cc');
        $bcc = $this->parseAddresses($data['bcc'] ?? '', 'bcc');
        $all = array_merge($to, $cc, $bcc);
        if (! $all) {
            throw ServiceException::make('recipients_required', 'Add at least one recipient.', 'to');
        }
        if (count($all) > self::MAX_RECIPIENTS) {
            throw ServiceException::make('too_many_recipients', 'You can send to at most '.self::MAX_RECIPIENTS.' recipients at once.', 'to');
        }
        $key = 'webmail-send:'.$box->id;
        if (RateLimiter::tooManyAttempts($key, self::SEND_PER_HOUR)) {
            throw ServiceException::make('rate_limited', 'Sending limit reached. Please try again later.', 'general', 429);
        }

        $html = HtmlSanitizer::clean((string) ($data['html'] ?? ''));
        $signature = trim((string) $box->signature);
        if ($signature !== '' && empty($data['skip_signature']) && ! str_contains($html, 'data-signature')) {
            $html .= '<div data-signature><br>--<br>'.nl2br(e($signature)).'</div>';
        }
        $text = $this->htmlToText($html);
        $parent = ! empty($data['in_reply_to']) ? MailMessage::where('mailbox_id', $box->id)->where('public_id', $data['in_reply_to'])->first() : null;
        $forwardOf = ! empty($data['forward_of']) ? MailMessage::where('mailbox_id', $box->id)->where('public_id', $data['forward_of'])->with('attachments')->first() : null;

        $attachments = $this->collectAttachments($files, $draft, $forwardOf);
        $size = strlen($html) + strlen($text) + array_sum(array_map(fn ($a) => $a['size'], $attachments));
        if ($box->quota_mb > 0 && ($this->usedBytes($box) + $size) > $box->quota_mb * 1048576) {
            throw ServiceException::make('quota_exceeded', 'Your mailbox is full. Delete some messages (and empty Trash) to send mail.', 'general', 409);
        }
        RateLimiter::hit($key, 3600);

        $messageId = $this->newMessageId($box);
        $sent = DB::transaction(function () use ($box, $draft, $to, $cc, $bcc, $data, $html, $text, $parent, $messageId, $size, $attachments) {
            $attrs = [
                'mailbox_id' => $box->id, 'folder' => 'sent', 'message_id' => $messageId,
                'in_reply_to' => $parent?->message_id, 'thread_key' => $parent?->thread_key ?? (string) Str::ulid(),
                'from_address' => $box->address, 'from_name' => $box->fromName(), 'to' => $to, 'cc' => $cc, 'bcc' => $bcc,
                'subject' => Str::limit((string) ($data['subject'] ?? ''), 250, '') ?: '(no subject)', 'body_html' => $html, 'body_text' => $text,
                'snippet' => $this->snippet($text, null), 'is_read' => true, 'has_attachments' => ! empty($attachments), 'size_bytes' => $size,
                'sent_at' => now(), 'delivery_status' => 'queued',
            ];
            if ($draft) {
                $draft->update($attrs);
                $sent = $draft;
            } else {
                $sent = MailMessage::create($attrs);
            }
            foreach ($attachments as $a) {
                if (($a['message_id'] ?? null) === $sent->id) {
                    continue; // already attached (draft)
                }
                $this->storeAttachment($sent, $a['filename'], $a['mime'], $a['content']);
            }

            return $sent->refresh();
        });

        // Local recipients get the message straight away; everyone else goes through SMTP.
        $external = [];
        $localFailures = [];
        foreach ($all as $r) {
            $local = Mailbox::where('address', $r['address'])->where('type', 'mailbox')->first();
            if ($local && $local->id !== $box->id) {
                if ($local->status !== 'active' || ! $this->deliverCopy($local, $sent)) {
                    $localFailures[] = $r['address'];
                }
            } elseif ($local && $local->id === $box->id) {
                $this->deliverCopy($box, $sent);
            } else {
                $external[] = $r['address'];
            }
        }
        if ($external) {
            Background::dispatch(new SendOutgoingMail($sent->id, $external));
        } else {
            $sent->update(['delivery_status' => $localFailures ? 'failed' : 'sent', 'delivery_error' => $localFailures ? 'Not delivered to: '.implode(', ', $localFailures) : null]);
        }
        if ($external && $localFailures) {
            $sent->update(['delivery_error' => 'Not delivered to: '.implode(', ', $localFailures)]);
        }

        return $sent;
    }

    /** @param UploadedFile[] $files */
    public function saveDraft(Mailbox $box, array $data, array $files = [], ?MailMessage $draft = null): MailMessage
    {
        $html = HtmlSanitizer::clean((string) ($data['html'] ?? ''));
        $text = $this->htmlToText($html);
        $attrs = [
            'mailbox_id' => $box->id, 'folder' => 'drafts', 'from_address' => $box->address, 'from_name' => $box->fromName(),
            'to' => $this->parseAddresses($data['to'] ?? '', 'to', false), 'cc' => $this->parseAddresses($data['cc'] ?? '', 'cc', false),
            'bcc' => $this->parseAddresses($data['bcc'] ?? '', 'bcc', false), 'subject' => Str::limit((string) ($data['subject'] ?? ''), 250, ''),
            'body_html' => $html, 'body_text' => $text, 'snippet' => $this->snippet($text, null), 'is_read' => true,
            'in_reply_to' => ! empty($data['in_reply_to']) ? MailMessage::where('mailbox_id', $box->id)->where('public_id', $data['in_reply_to'])->value('message_id') : null,
        ];
        $draft = $draft ? tap($draft)->update($attrs) : MailMessage::create($attrs + ['thread_key' => (string) Str::ulid()]);
        foreach ($this->collectAttachments($files, null, null) as $a) {
            $this->storeAttachment($draft, $a['filename'], $a['mime'], $a['content']);
        }
        $draft->update(['has_attachments' => $draft->attachments()->exists(), 'size_bytes' => strlen($html) + (int) $draft->attachments()->sum('size_bytes')]);
        $this->refreshUsage($box);

        return $draft;
    }

    /** Bulk actions from the list / message toolbar. Returns the number of affected messages. */
    public function apply(Mailbox $box, array $publicIds, string $action, ?string $labelId = null): int
    {
        $q = MailMessage::where('mailbox_id', $box->id)->whereIn('public_id', array_slice($publicIds, 0, 500));
        $n = 0;
        switch ($action) {
            case 'read': $n = $q->update(['is_read' => true]);
                break;
            case 'unread': $n = $q->update(['is_read' => false]);
                break;
            case 'star': $n = $q->update(['is_starred' => true]);
                break;
            case 'unstar': $n = $q->update(['is_starred' => false]);
                break;
            case 'important': $n = $q->update(['is_important' => true]);
                break;
            case 'unimportant': $n = $q->update(['is_important' => false]);
                break;
            case 'archive': $n = $this->move($q, 'archive');
                break;
            case 'inbox': $n = $this->move($q, 'inbox');
                break;
            case 'trash': $n = $this->move($q, 'trash');
                break;
            case 'spam':
                $senders = (clone $q)->whereNotIn('folder', ['sent', 'drafts'])->pluck('from_address')->map(fn ($a) => strtolower($a))->all();
                $n = $this->move($q->whereNotIn('folder', ['sent', 'drafts']), 'spam');
                $this->blockSenders($box, $senders);
                break;
            case 'not_spam':
                $senders = (clone $q)->where('folder', 'spam')->pluck('from_address')->map(fn ($a) => strtolower($a))->all();
                $n = $this->move($q->where('folder', 'spam'), 'inbox');
                $this->unblockSenders($box, $senders);
                break;
            case 'restore':
                foreach ($q->where('folder', 'trash')->get() as $m) {
                    $m->update(['folder' => $m->previous_folder && $m->previous_folder !== 'trash' ? $m->previous_folder : 'inbox', 'previous_folder' => null]);
                    $n++;
                }
                break;
            case 'delete_forever':
                foreach ($q->whereIn('folder', ['trash', 'spam'])->with('attachments')->get() as $m) {
                    $this->destroy($m);
                    $n++;
                }
                $this->refreshUsage($box);
                break;
            case 'label':
            case 'unlabel':
                $label = $box->labels()->where('public_id', $labelId)->first()
                    ?? throw ServiceException::make('label_not_found', 'Choose a label.', 'label');
                $ids = $q->pluck('id')->all();
                $action === 'label' ? $label->messages()->syncWithoutDetaching($ids) : $label->messages()->detach($ids);
                $n = count($ids);
                break;
            default:
                throw ServiceException::make('invalid_action', 'Unknown action.', 'action');
        }

        return $n;
    }

    /** Permanently empty Trash or Spam. */
    public function emptyFolder(Mailbox $box, string $folder): int
    {
        abort_unless(in_array($folder, ['trash', 'spam'], true), 404);
        $n = 0;
        MailMessage::where('mailbox_id', $box->id)->where('folder', $folder)->with('attachments')->chunkById(200, function ($chunk) use (&$n) {
            foreach ($chunk as $m) {
                $this->destroy($m);
                $n++;
            }
        });
        $this->refreshUsage($box);

        return $n;
    }

    public function usedBytes(Mailbox $box): int
    {
        return (int) MailMessage::where('mailbox_id', $box->id)->sum('size_bytes');
    }

    public function refreshUsage(Mailbox $box): void
    {
        $box->forceFill(['used_mb' => (int) ceil($this->usedBytes($box) / 1048576), 'usage_synced_at' => now()])->saveQuietly();
    }

    public function parseAddresses(?string $input, string $field, bool $strict = true): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', (string) $input) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $name = null;
            if (preg_match('/^(.*)<([^>]+)>$/', $part, $mm)) {
                $name = trim(trim($mm[1]), '"\' ') ?: null;
                $part = trim($mm[2]);
            }
            $addr = strtolower($part);
            if (! filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                if ($strict) {
                    throw ServiceException::make('invalid_recipient', "'{$part}' is not a valid email address.", $field);
                }

                continue;
            }
            $out[$addr] = ['address' => $addr, 'name' => $name ? Str::limit($name, 120, '') : null];
        }

        return array_values($out);
    }

    // ------------------------------------------------------------------------------------------

    private function deliverCopy(Mailbox $to, MailMessage $sent): bool
    {
        $atts = $sent->attachments->map(fn (MailAttachment $a) => ['filename' => $a->filename, 'mime' => $a->mime_type, 'content' => (string) Storage::disk($a->disk)->get($a->path)])->all();

        return $this->deliver($to, [
            'from_address' => $sent->from_address, 'from_name' => $sent->from_name, 'to' => $sent->to, 'cc' => $sent->cc,
            'subject' => $sent->subject, 'text' => $sent->body_text, 'html' => $sent->body_html, 'message_id' => $sent->message_id,
            'in_reply_to' => $sent->in_reply_to, 'attachments' => $atts,
        ]) !== null;
    }

    private function maybeAutoReply(Mailbox $box, MailMessage $msg): void
    {
        $ar = (array) $box->setting('auto_reply', []);
        if (empty($ar['enabled']) || empty($ar['body'])) {
            return;
        }
        if (! empty($ar['until']) && now()->gt(Carbon::parse($ar['until'])->endOfDay())) {
            return;
        }
        $from = strtolower($msg->from_address);
        if ($from === $box->address || preg_match('/^(no-?reply|mailer-daemon|postmaster|bounce)/i', $from)) {
            return;
        }
        if (! Cache::add('autoreply:'.$box->id.':'.sha1($from), 1, now()->addDay())) {
            return; // at most one auto-reply per sender per day
        }
        try {
            $this->send($box, [
                'to' => $from, 'subject' => ($ar['subject'] ?? '') ?: 'Re: '.($msg->subject ?? ''),
                'html' => nl2br(e((string) $ar['body'])), 'in_reply_to' => $msg->public_id, 'skip_signature' => true,
            ]);
        } catch (\Throwable) {
            // auto-reply is best effort
        }
    }

    private function move($q, string $folder): int
    {
        $n = 0;
        foreach ($q->get() as $m) {
            if ($m->folder === $folder) {
                continue;
            }
            $m->update(['previous_folder' => $m->folder, 'folder' => $folder]);
            $n++;
        }

        return $n;
    }

    private function destroy(MailMessage $m): void
    {
        foreach ($m->attachments as $a) {
            Storage::disk($a->disk)->delete($a->path);
        }
        $m->delete();
    }

    private function blockSenders(Mailbox $box, array $senders): void
    {
        $settings = $box->settings ?? [];
        $list = array_values(array_unique(array_merge((array) ($settings['blocked_senders'] ?? []), array_filter($senders, fn ($s) => $s !== $box->address))));
        $settings['blocked_senders'] = array_slice($list, -500);
        $box->forceFill(['settings' => $settings])->save();
    }

    private function unblockSenders(Mailbox $box, array $senders): void
    {
        $settings = $box->settings ?? [];
        $settings['blocked_senders'] = array_values(array_diff((array) ($settings['blocked_senders'] ?? []), $senders));
        $box->forceFill(['settings' => $settings])->save();
    }

    /** @return array<int,array{filename:string,mime:string,content:string,size:int,message_id?:int}> */
    private function collectAttachments(array $files, ?MailMessage $draft, ?MailMessage $forwardOf): array
    {
        $out = [];
        foreach ([$draft, $forwardOf] as $src) {
            foreach ($src?->attachments ?? [] as $a) {
                $content = (string) Storage::disk($a->disk)->get($a->path);
                $out[] = ['filename' => $a->filename, 'mime' => $a->mime_type, 'content' => $content, 'size' => strlen($content), 'message_id' => $src === $draft ? $draft->id : null];
            }
        }
        foreach ($files as $f) {
            if (! $f instanceof UploadedFile || ! $f->isValid()) {
                continue;
            }
            $content = (string) file_get_contents($f->getRealPath());
            $out[] = ['filename' => $this->safeFilename($f->getClientOriginalName()), 'mime' => $f->getMimeType() ?: 'application/octet-stream', 'content' => $content, 'size' => strlen($content)];
        }
        if (array_sum(array_column($out, 'size')) > self::MAX_ATTACHMENT_BYTES) {
            throw ServiceException::make('attachments_too_large', 'Attachments can be at most 20 MB in total.', 'attachments');
        }

        return $out;
    }

    private function storeAttachment(MailMessage $msg, string $filename, string $mime, string $content): MailAttachment
    {
        $path = 'mail/'.$msg->mailbox_id.'/'.Str::ulid().'.bin';
        Storage::disk('local')->put($path, $content);

        return $msg->attachments()->create([
            'filename' => $this->safeFilename($filename), 'mime_type' => Str::limit($mime, 120, ''), 'size_bytes' => strlen($content),
            'disk' => 'local', 'path' => $path,
        ]);
    }

    private function safeFilename(string $name): string
    {
        $name = preg_replace('/[\x00-\x1f\/\\\\:*?"<>|]+/', '_', $name) ?: 'attachment';

        return Str::limit($name, 200, '');
    }

    private function threadKeyFor(Mailbox $box, ?string $inReplyTo): string
    {
        $id = $this->cleanId($inReplyTo);
        if ($id && ($key = MailMessage::where('mailbox_id', $box->id)->where('message_id', $id)->value('thread_key'))) {
            return $key;
        }

        return (string) Str::ulid();
    }

    private function normalizeList(array $list): array
    {
        return collect($list)->map(fn ($a) => is_array($a) ? ['address' => strtolower((string) ($a['address'] ?? '')), 'name' => $a['name'] ?? null] : ['address' => strtolower((string) $a), 'name' => null])
            ->filter(fn ($a) => $a['address'] !== '')->take(100)->values()->all();
    }

    private function snippet(?string $text, ?string $html): string
    {
        $t = $text !== null && trim($text) !== '' ? $text : $this->htmlToText((string) $html);

        return Str::limit(trim(preg_replace('/\s+/', ' ', $t)), 190, '…');
    }

    public function htmlToText(string $html): string
    {
        $html = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|li|h[1-6]|tr)>/i'], "\n", $html);

        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5));
    }

    private function newMessageId(Mailbox $box): string
    {
        return Str::lower((string) Str::ulid()).'@'.Str::after($box->address, '@');
    }

    private function cleanId(?string $id): ?string
    {
        $id = trim((string) $id, " <>\t\r\n");

        return $id === '' ? null : Str::limit($id, 250, '');
    }
}
