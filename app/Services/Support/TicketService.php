<?php

namespace App\Services\Support;

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Audit\AuditLogger;

class TicketService
{
    public const CATEGORIES = ['general', 'billing', 'subdomain', 'mail', 'abuse'];

    public function __construct(private AuditLogger $audit) {}

    public function open(User $user, string $subject, string $body, string $category = 'general', string $priority = 'normal'): SupportTicket
    {
        $ticket = SupportTicket::create([
            'user_id' => $user->id, 'tenant_id' => $user->tenant_id, 'subject' => $subject,
            'category' => in_array($category, self::CATEGORIES, true) ? $category : 'general',
            'priority' => in_array($priority, ['low', 'normal', 'high'], true) ? $priority : 'normal',
            'status' => 'awaiting_staff', 'last_reply_at' => now(),
        ]);
        $ticket->messages()->create(['user_id' => $user->id, 'is_staff' => false, 'body' => $body]);

        return $ticket;
    }

    public function reply(SupportTicket $ticket, User $author, string $body, bool $asStaff): void
    {
        $ticket->messages()->create(['user_id' => $author->id, 'is_staff' => $asStaff, 'body' => $body]);
        $ticket->update(['status' => $asStaff ? 'awaiting_customer' : 'awaiting_staff', 'last_reply_at' => now()]);
        if ($asStaff) {
            $this->audit->log('ticket.staff_reply', $ticket, [], $author);
        }
    }
}
