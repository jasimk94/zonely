<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): View
    {
        return view('customer.support.index', ['tickets' => SupportTicket::visibleTo($request->user())->latest('last_reply_at')->paginate(20)]);
    }

    public function create(): View
    {
        return view('customer.support.create', ['categories' => TicketService::CATEGORIES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['subject' => 'required|string|max:200', 'body' => 'required|string|max:10000', 'category' => 'required|in:'.implode(',', TicketService::CATEGORIES), 'priority' => 'nullable|in:low,normal,high']);
        $ticket = $this->tickets->open($request->user(), $data['subject'], $data['body'], $data['category'], $data['priority'] ?? 'normal');

        return redirect()->route('dashboard.support.show', $ticket)->with('success', 'Ticket opened. Our team will reply soon.');
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $this->authorize('view', $ticket);

        return view('customer.support.show', ['ticket' => $ticket->load('messages.user')]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $this->tickets->reply($ticket, $request->user(), $data['body'], false);

        return back()->with('success', 'Reply sent.');
    }

    public function close(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);
        $ticket->update(['status' => 'closed']);

        return back()->with('success', 'Ticket closed.');
    }
}
