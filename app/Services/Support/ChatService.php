<?php

namespace App\Services\Support;

use App\Exceptions\ServiceException;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Built-in live chat. Signed-in customers are matched by account; guests by an unguessable
 * token kept in an encrypted, HTTP-only cookie. Messages are plain text (escaped on output).
 */
class ChatService
{
    public const COOKIE = 'zonely_chat';

    public const MAX_LENGTH = 2000;

    public function current(Request $request): ?ChatConversation
    {
        if ($user = $request->user()) {
            return ChatConversation::where('user_id', $user->id)->where('status', 'open')->latest('id')->first();
        }
        $token = (string) $request->cookie(self::COOKIE);

        return strlen($token) === 64 ? ChatConversation::where('guest_token', hash('sha256', $token))->where('status', 'open')->first() : null;
    }

    public function start(Request $request, ?string $name, ?string $email): ChatConversation
    {
        $settings = SupportWidgets::get();
        if (! $settings['chat_enabled']) {
            throw ServiceException::make('chat_disabled', 'Live chat is not available right now.', 'general', 403);
        }
        if ($existing = $this->current($request)) {
            return $existing;
        }
        $user = $request->user();
        if (! $user && ! $settings['chat_guests']) {
            throw ServiceException::make('chat_login_required', 'Please sign in to start a chat.', 'general', 403);
        }
        $data = ['status' => 'open', 'ip_address' => $request->ip(), 'last_message_at' => now()];
        if ($user) {
            $data += ['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email];
        } else {
            $token = Str::random(64);
            Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 30, null, null, null, true, false, 'lax'));
            $data += ['guest_token' => hash('sha256', $token), 'name' => $name ? Str::limit(trim($name), 120, '') : null, 'email' => $email];
        }
        $conversation = ChatConversation::create($data);
        if ($settings['chat_greeting'] !== '') {
            $conversation->messages()->create(['sender' => 'system', 'body' => $settings['chat_greeting']]);
        }

        return $conversation;
    }

    public function post(ChatConversation $conversation, string $sender, string $body, ?User $agent = null): ChatMessage
    {
        $body = trim(preg_replace("/\r\n?/", "\n", $body));
        if ($body === '') {
            throw ServiceException::make('empty_message', 'Type a message first.', 'body');
        }
        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw ServiceException::make('message_too_long', 'Messages can be up to '.self::MAX_LENGTH.' characters.', 'body');
        }
        if ($conversation->status !== 'open' && $sender === 'visitor') {
            throw ServiceException::make('chat_closed', 'This chat has ended. Start a new one.', 'general', 409);
        }

        return DB::transaction(function () use ($conversation, $sender, $body, $agent) {
            $msg = $conversation->messages()->create(['sender' => $sender, 'agent_id' => $agent?->id, 'body' => $body]);
            $conversation->forceFill(array_filter([
                'last_message_at' => now(),
                'assigned_to' => $agent && ! $conversation->assigned_to ? $agent->id : null,
                'agent_read_at' => $sender === 'agent' ? now() : null,
                'visitor_read_at' => $sender === 'visitor' ? now() : null,
                'status' => $sender === 'agent' ? 'open' : null,
            ]))->save();

            return $msg;
        });
    }

    /** @return array<int, array{id:int,sender:string,body:string,agent:?string,at:string}> */
    public function payload(ChatConversation $conversation, int $after = 0): array
    {
        return $conversation->messages()->where('id', '>', $after)->orderBy('id')->limit(200)->with('agent:id,name')->get()
            ->map(fn (ChatMessage $m) => [
                'id' => $m->id, 'sender' => $m->sender, 'body' => $m->body,
                'agent' => $m->sender === 'agent' ? (Str::before((string) $m->agent?->name, ' ') ?: 'Support') : null,
                'at' => $m->created_at->toIso8601String(),
            ])->all();
    }
}
