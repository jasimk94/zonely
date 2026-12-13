@extends('layouts.admin')
@section('title', 'Live chat')
@section('content')
<x-page-header title="Live chat" eyebrow="Trust & support" subtitle="Reply to visitors and customers in real time. New messages appear automatically.">
    <x-slot:actions><a href="{{ route('admin.live-chat.settings') }}" class="btn-secondary">Widget settings</a></x-slot:actions>
</x-page-header>

@unless ($settings['chat_enabled'])
    <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Live chat is turned off, so visitors cannot start new chats. Turn it on in <a href="{{ route('admin.live-chat.settings') }}" class="font-semibold underline">Widget settings</a>.</div>
@endunless

<div class="card grid min-h-[560px] overflow-hidden lg:grid-cols-[320px_1fr]">
    <aside @class(['border-slate-100 lg:border-r', 'hidden lg:block' => $active])>
        <div class="flex gap-1 border-b border-slate-100 p-2 text-sm">
            @foreach (['open' => 'Open', 'closed' => 'Closed'] as $k => $t)
                <a href="{{ route('admin.live-chat', ['status' => $k]) }}" @class(['flex-1 rounded-lg px-3 py-1.5 text-center', 'bg-slate-100 font-semibold text-slate-900' => $status === $k, 'text-slate-500 hover:bg-slate-50' => $status !== $k])>{{ $t }}</a>
            @endforeach
        </div>
        <ul class="divide-y divide-slate-100">
            @forelse ($conversations as $c)
                @php $unread = $c->status === 'open' && $c->last_message_at && (! $c->agent_read_at || $c->agent_read_at->lt($c->last_message_at)); @endphp
                <li>
                    <a href="{{ route('admin.live-chat', ['status' => $status, 'c' => $c->public_id]) }}" @class(['flex items-start gap-3 px-4 py-3 hover:bg-slate-50', 'bg-slate-50' => $active?->id === $c->id])>
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-200 text-sm font-semibold uppercase text-slate-700">{{ mb_substr($c->displayName(), 0, 1) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span @class(['truncate text-sm', 'font-semibold text-slate-900' => $unread, 'text-slate-700' => ! $unread])>{{ $c->displayName() }}</span>
                                @if (! $c->user_id)<span class="rounded bg-slate-100 px-1.5 text-[10px] text-slate-500">Guest</span>@endif
                            </span>
                            <span class="block truncate text-xs text-slate-500">{{ \Illuminate\Support\Str::limit(optional($c->messages()->where('sender', '!=', 'system')->latest('id')->first())->body, 60) ?: 'No messages yet' }}</span>
                        </span>
                        <span class="flex shrink-0 flex-col items-end gap-1">
                            <span class="text-[11px] text-slate-400">{{ $c->last_message_at?->diffForHumans(null, true) }}</span>
                            @if ($unread)<span class="size-2 rounded-full bg-rose-500" aria-label="Unread"></span>@endif
                        </span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-12"><x-empty title="No {{ $status }} chats" /></li>
            @endforelse
        </ul>
        @if ($conversations->hasPages())<div class="border-t border-slate-100 p-3">{{ $conversations->links() }}</div>@endif
    </aside>

    <section @class(['flex min-h-[560px] flex-col', 'hidden lg:flex' => ! $active])>
        @if ($active)
            <header class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-4 py-3">
                <a href="{{ route('admin.live-chat', ['status' => $status]) }}" class="btn-ghost btn-sm lg:hidden" aria-label="Back">‹ Back</a>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate font-semibold text-slate-900">{{ $active->displayName() }}</h2>
                    <p class="truncate text-xs text-slate-500">
                        {{ $active->email ?: 'No email given' }}
                        @if ($active->user)· <a href="{{ route('admin.customers.show', $active->user) }}" class="underline">Customer account</a>@endif
                        · started {{ $active->created_at->diffForHumans() }}
                    </p>
                </div>
                @if ($active->status === 'open')
                    <form method="POST" action="{{ route('admin.live-chat.close', $active) }}">@csrf<button class="btn-secondary btn-sm">Close chat</button></form>
                @else
                    <x-badge>closed</x-badge>
                @endif
            </header>
            <div class="flex flex-1 flex-col" x-data="agentChat(@js(['messages' => route('admin.live-chat.messages', $active), 'reply' => route('admin.live-chat.reply', $active)]))">
                <div x-ref="log" class="flex-1 space-y-2 overflow-y-auto bg-slate-50 p-4 text-sm" style="max-height: 60vh" aria-live="polite">
                    <template x-for="m in messages" :key="m.id">
                        <div :class="m.sender === 'agent' ? 'flex justify-end' : (m.sender === 'system' ? 'flex justify-center' : 'flex justify-start')">
                            <div :class="m.sender === 'agent' ? 'bg-slate-800 text-white rounded-2xl rounded-br-md' : (m.sender === 'system' ? 'text-xs text-slate-500' : 'bg-white text-slate-800 rounded-2xl rounded-bl-md shadow-xs')" class="max-w-[80%] whitespace-pre-line break-words px-3 py-2">
                                <span x-show="m.sender === 'agent'" class="mb-0.5 block text-[11px] text-white/70" x-text="m.agent"></span>
                                <span x-text="m.body"></span>
                                <span x-show="m.sender !== 'system'" class="mt-0.5 block text-right text-[10px] opacity-60" x-text="new Date(m.at).toLocaleString([], { hour: 'numeric', minute: '2-digit', month: 'short', day: 'numeric' })"></span>
                            </div>
                        </div>
                    </template>
                </div>
                <form @submit.prevent="send()" class="flex items-end gap-2 border-t border-slate-100 p-3">
                    <textarea x-model="body" rows="2" maxlength="2000" placeholder="Write a reply… (Enter to send, Shift+Enter for a new line)" aria-label="Reply" class="input flex-1 resize-none"
                              @keydown.enter.prevent="if (!$event.shiftKey) send(); else body += '\n'"></textarea>
                    <button class="btn-primary" :disabled="sending || !body.trim()">Send</button>
                </form>
                <p x-show="error" x-text="error" class="px-3 pb-3 text-xs text-rose-600"></p>
            </div>
        @else
            <div class="grid flex-1 place-items-center p-8 text-center text-sm text-slate-500">Select a chat to view the conversation.</div>
        @endif
    </section>
</div>

<script>
function agentChat(cfg) {
    return {
        messages: [], body: '', sending: false, error: '',
        get last() { return this.messages.length ? this.messages[this.messages.length - 1].id : 0; },
        init() { this.load(); setInterval(() => this.load(), 4000); },
        add(list) { const f = list.filter(m => !this.messages.some(x => x.id === m.id)); if (!f.length) return; this.messages.push(...f); this.$nextTick(() => { this.$refs.log.scrollTop = this.$refs.log.scrollHeight; }); },
        load() { fetch(cfg.messages + '?after=' + this.last, { headers: { 'Accept': 'application/json' } }).then(r => r.ok ? r.json() : null).then(d => d && this.add(d.messages)).catch(() => {}); },
        send() {
            const text = this.body.trim(); if (!text) return; this.sending = true; this.error = '';
            fetch(cfg.reply, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ body: text, after: this.last }) })
                .then(async r => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message || 'Reply not sent.'); return d; })
                .then(d => { this.body = ''; this.add(d.messages); }).catch(e => this.error = e.message).finally(() => this.sending = false);
        },
    };
}
</script>
@endsection
