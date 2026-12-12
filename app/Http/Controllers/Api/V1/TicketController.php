<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TicketResource;
use App\Models\SupportTicket;
use App\Services\Support\TicketService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::ok(SupportTicket::visibleTo($request->user())->latest('last_reply_at')->paginate(25)->through(fn ($t) => new TicketResource($t)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['subject' => 'required|string|max:200', 'body' => 'required|string|max:10000', 'category' => 'nullable|string', 'priority' => 'nullable|in:low,normal,high']);
        $ticket = $this->tickets->open($request->user(), $data['subject'], $data['body'], $data['category'] ?? 'general', $data['priority'] ?? 'normal');

        return ApiResponse::ok(new TicketResource($ticket->load('messages')), 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        return ApiResponse::ok(new TicketResource($ticket->load('messages')));
    }

    public function reply(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->authorize('update', $ticket);
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $this->tickets->reply($ticket, $request->user(), $data['body'], false);

        return ApiResponse::ok(new TicketResource($ticket->refresh()->load('messages')));
    }
}
