<?php

namespace App\Jobs;

use App\Services\Mail\SmtpSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Message;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Re-sends an inbound message for a forwarding address to its external destination via the admin SMTP server. */
class ForwardInboundMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $forwardingAddress, public string $destination, public array $message) {}

    public function handle(): void
    {
        $mailer = SmtpSettings::mailerName();
        if (! $mailer) {
            Log::warning('Forwarding skipped: outgoing SMTP server is not configured', ['address' => $this->forwardingAddress]);

            return;
        }
        $m = $this->message;
        Mail::mailer($mailer)->send([], [], function (Message $mail) use ($m) {
            // Send from the forwarding address (our domain) and keep the original sender as Reply-To,
            // so SPF/DMARC of the original sender's domain is not broken.
            $mail->from($this->forwardingAddress, ($m['from_name'] ?? $m['from_address'] ?? '').' via '.$this->forwardingAddress)
                ->replyTo($m['from_address'] ?? $this->forwardingAddress)
                ->to($this->destination)->subject((string) ($m['subject'] ?? ''));
            if (! empty($m['html'])) {
                $mail->html((string) $m['html']);
            }
            $mail->text((string) ($m['text'] ?? ''));
            foreach ($m['attachments'] ?? [] as $a) {
                $mail->attachData((string) $a['content'], (string) $a['filename'], ['mime' => $a['mime'] ?? 'application/octet-stream']);
            }
        });
    }
}
