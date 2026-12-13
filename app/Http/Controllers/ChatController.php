<?php

namespace App\Http\Controllers;

use App\Services\Support\ChatService;
use App\Services\Support\SupportWidgets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Visitor side of the live chat widget (JSON, polled every few seconds while the panel is open). */
class ChatController extends Controller
{
    public function __construct(private ChatService $chat) {}

    public function show(Request $request): JsonResponse
    {
        $s = SupportWidgets::get();
        $c = $s['chat_enabled'] ? $this->chat->current($request) : null;
        if ($c) {
            $c->forceFill(['visitor_read_at' => now()])->save();
        }

        return response()->json([
            'enabled' => $s['chat_enabled'],
            'needs_details' => ! $request->user() && ! $c,
            'guests_allowed' => $s['chat_guests'],
            'conversation' => $c?->public_id,
            'status' => $c?->status,
            'messages' => $c ? $this->chat->payload($c, (int) $request->query('after', 0)) : [],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'body' => 'required|string|max:'.ChatService::MAX_LENGTH,
            'name' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:254',
        ]);
        $c = $this->chat->current($request) ?? $this->chat->start($request, $data['name'] ?? null, $data['email'] ?? null);
        $msg = $this->chat->post($c, 'visitor', $data['body']);

        return response()->json(['conversation' => $c->public_id, 'messages' => $this->chat->payload($c, (int) $request->input('after', 0)), 'id' => $msg->id], 201);
    }
}
