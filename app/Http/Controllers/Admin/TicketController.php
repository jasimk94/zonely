<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.support.index', ['tickets' => SupportTicket::with('user', 'assignee')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where('status', '!=', 'closed'))
            ->latest('last_reply_at')->paginate(30)->withQueryString()]);
    }

    public function show(SupportTicket $ticket): View
    {
        return view('admin.support.show', ['ticket' => $ticket->load('messages.user', 'user'), 'staff' => User::whereIn('role', User::STAFF_ROLES)->orderBy('name')->get()]);
    }

    public function reply(Request $request, SupportTicket $ticket, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $tickets->reply($ticket, $request->user(), $data['body'], true);
        $ticket->user->notify(new \App\Notifications\PlatformNotification('service_suspended', ['target' => 'Support ticket: '.$ticket->subject, 'reason' => 'A staff member replied.']));

        return back()->with('success', 'Reply sent.');
    }

    public function update(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:open,awaiting_customer,awaiting_staff,closed', 'priority' => 'required|in:low,normal,high', 'assigned_to' => 'nullable|exists:users,id']);
        $ticket->update($data);

        return back()->with('success', 'Ticket updated.');
    }
}
