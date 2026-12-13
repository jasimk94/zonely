<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Services\Audit\AuditLogger;
use App\Services\Support\ChatService;
use App\Services\Support\SupportWidgets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → WhatsApp & Live Chat: widget settings plus the agent console. */
class LiveChatController extends Controller
{
    public function __construct(private ChatService $chat, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'open') === 'closed' ? 'closed' : 'open';
        $conversations = ChatConversation::where('status', $status)->with('user:id,name,email')->orderByDesc('last_message_at')->paginate(30)->withQueryString();
        $active = $request->query('c') ? ChatConversation::where('public_id', $request->query('c'))->with('user')->first() : null;
        if ($active) {
            $active->forceFill(['agent_read_at' => now()])->save();
        }

        return view('admin.live-chat.index', ['conversations' => $conversations, 'active' => $active, 'status' => $status, 'settings' => SupportWidgets::get()]);
    }

    public function messages(Request $request, ChatConversation $conversation): JsonResponse
    {
        $conversation->forceFill(['agent_read_at' => now()])->save();

        return response()->json(['status' => $conversation->status, 'messages' => $this->chat->payload($conversation, (int) $request->query('after', 0))]);
    }

    public function reply(Request $request, ChatConversation $conversation): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['body' => 'required|string|max:'.ChatService::MAX_LENGTH]);
        $this->chat->post($conversation, 'agent', $data['body'], $request->user());
        if ($request->expectsJson()) {
            return response()->json(['messages' => $this->chat->payload($conversation, (int) $request->input('after', 0))], 201);
        }

        return redirect()->route('admin.live-chat', ['c' => $conversation->public_id]);
    }

    public function close(ChatConversation $conversation): RedirectResponse
    {
        $conversation->messages()->create(['sender' => 'system', 'body' => 'This chat was closed by support.']);
        $conversation->update(['status' => 'closed']);

        return redirect()->route('admin.live-chat')->with('success', 'Chat closed. It stays in the Closed list.');
    }

    /** Open chats with unread visitor messages, for the console badge. */
    public function unread(): JsonResponse
    {
        $n = ChatConversation::where('status', 'open')->whereNotNull('last_message_at')
            ->where(fn ($q) => $q->whereNull('agent_read_at')->orWhereColumn('agent_read_at', '<', 'last_message_at'))->count();

        return response()->json(['unread' => $n]);
    }

    public function settings(): View
    {
        return view('admin.live-chat.settings', ['s' => SupportWidgets::get()]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'whatsapp_enabled' => 'nullable|boolean',
            'whatsapp_number' => ['nullable', 'required_if:whatsapp_enabled,1', 'string', 'max:24', 'regex:/^\+?[0-9 ()-]{8,24}$/'],
            'whatsapp_message' => 'nullable|string|max:500',
            'whatsapp_label' => 'nullable|string|max:40',
            'chat_enabled' => 'nullable|boolean',
            'chat_title' => 'nullable|string|max:60',
            'chat_greeting' => 'nullable|string|max:500',
            'chat_offline_message' => 'nullable|string|max:500',
            'chat_guests' => 'nullable|boolean',
            'chat_hours' => 'nullable|string|max:120',
            'show_public' => 'nullable|boolean',
            'show_dashboard' => 'nullable|boolean',
            'position' => 'required|in:left,right',
        ], ['whatsapp_number.regex' => 'Enter the number in international format, for example +8801XXXXXXXXX.']);
        SupportWidgets::save($data);
        $this->audit->log('settings.support_widgets_updated', null, ['whatsapp' => (bool) ($data['whatsapp_enabled'] ?? false), 'chat' => (bool) ($data['chat_enabled'] ?? false)]);

        return back()->with('success', 'WhatsApp and Live Chat settings saved.');
    }
}
