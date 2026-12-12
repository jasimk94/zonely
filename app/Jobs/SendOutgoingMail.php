<?php

namespace App\Jobs;

use App\Models\MailAttachment;
use App\Models\MailMessage;
use App\Services\Mail\SmtpSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Delivers a webmail message to external recipients through the admin SMTP server. */
class SendOutgoingMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @param array<int,string> $recipients */
    public function __construct(public int $messageId, public array $recipients) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(): void
    {
        $msg = MailMessage::with('attachments', 'mailbox')->find($this->messageId);
        if (! $msg) {
            return;
        }
        $mailer = SmtpSettings::mailerName();
        if (! $mailer) {
            $msg->update(['delivery_status' => 'failed', 'delivery_error' => 'The outgoing mail server is not configured yet. Delivered only to recipients on this platform.']);

            return;
        }
        $to = collect($msg->to ?? [])->pluck('address')->intersect($this->recipients)->values()->all();
        $cc = collect($msg->cc ?? [])->pluck('address')->intersect($this->recipients)->values()->all();
        $bcc = array_values(array_diff($this->recipients, $to, $cc));
        if (! $to) {
            [$to, $bcc] = [$bcc ? [array_shift($bcc)] : [], $bcc];
        }

        try {
            Mail::mailer($mailer)->send([], [], function (Message $m) use ($msg, $to, $cc, $bcc) {
                $m->from($msg->from_address, $msg->from_name)->to($to)->subject((string) $msg->subject);
                if ($cc) {
                    $m->cc($cc);
                }
                if ($bcc) {
                    $m->bcc($bcc);
                }
                $m->html((string) $msg->body_html)->text((string) $msg->body_text);
                foreach ($msg->attachments as $a) {
                    /** @var MailAttachment $a */
                    $m->attachData((string) Storage::disk($a->disk)->get($a->path), $a->filename, ['mime' => $a->mime_type]);
                }
                $headers = $m->getSymfonyMessage()->getHeaders();
                $headers->remove('Message-ID');
                $headers->addIdHeader('Message-ID', $msg->message_id);
                if ($msg->in_reply_to) {
                    $headers->addIdHeader('In-Reply-To', $msg->in_reply_to);
                    $headers->addIdHeader('References', $msg->in_reply_to);
                }
            });
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries) {
                $msg->update(['delivery_status' => 'queued', 'delivery_error' => 'Retrying: '.Str::limit($e->getMessage(), 200)]);
                $this->release($this->backoff()[$this->attempts() - 1] ?? 120);

                return;
            }
            $msg->update(['delivery_status' => 'failed', 'delivery_error' => Str::limit($e->getMessage(), 250)]);

            return;
        }
        $msg->update(['delivery_status' => 'sent', 'delivery_error' => $msg->delivery_error && str_starts_with($msg->delivery_error, 'Not delivered') ? $msg->delivery_error : null]);
    }
}
