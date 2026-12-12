<?php

namespace App\Notifications;

use App\Models\NotificationTemplate;
use App\Services\Notifications\Notifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Templated notification. Admin-managed templates (notification_templates) override defaults.
 * Placeholders are substituted with plain text; mail rendering escapes everything.
 */
class PlatformNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300];

    public function __construct(public string $key, public array $data = []) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $body] = $this->render($notifiable);

        return (new MailMessage)->subject($subject)->greeting('Hello '.$notifiable->name)->line($body)
            ->action('Open dashboard', url('/dashboard'));
    }

    public function toArray(object $notifiable): array
    {
        [$subject, $body] = $this->render($notifiable);

        return ['key' => $this->key, 'title' => $subject, 'body' => $body, 'data' => $this->data];
    }

    public function render(object $notifiable): array
    {
        $template = NotificationTemplate::where('key', $this->key)->where('is_active', true)->first();
        [$subject, $body] = $template ? [$template->subject, $template->body] : (Notifier::KEYS[$this->key] ?? [$this->key, '']);
        $vars = array_merge(['app' => config('app.name'), 'name' => $notifiable->name ?? ''], $this->data);
        $replace = [];
        foreach ($vars as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $replace['{'.$k.'}'] = (string) $v;
            }
        }

        return [strtr($subject, $replace), strtr($body, $replace)];
    }
}
