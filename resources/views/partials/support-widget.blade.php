@php
    $sw = \App\Services\Support\SupportWidgets::get();
    $wa = \App\Services\Support\SupportWidgets::whatsappUrl($sw);
    $side = $sw['position'] === 'left' ? 'left-4 sm:left-6' : 'right-4 sm:right-6';
    $guest = ! auth()->check();
@endphp
@if (\App\Services\Support\SupportWidgets::visibleOn($area ?? 'public'))
<div class="fixed bottom-4 z-50 flex flex-col gap-3 sm:bottom-6 {{ $side }} {{ $sw['position'] === 'left' ? 'items-start' : 'items-end' }}"
     x-data="supportChat(@js(['show' => route('chat.show'), 'store' => route('chat.store'), 'guest' => $guest, 'guestsAllowed' => $sw['chat_guests'], 'login' => route('login')]))"
     @keydown.escape.window="open = false">

    {{-- Chat panel --}}
    @if ($sw['chat_enabled'])
    <section x-show="open" x-cloak x-transition.origin.bottom role="dialog" aria-label="{{ $sw['chat_title'] }}"
             class="flex h-[min(560px,calc(100vh-7rem))] w-[calc(100vw-2rem)] max-w-sm flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <header class="flex items-center gap-3 px-4 py-3 text-white" style="background: var(--brand)">
            <span class="grid size-9 place-items-center rounded-full bg-white/20">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/></svg>
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="truncate text-sm font-semibold">{{ $sw['chat_title'] }}</h2>
                <p class="truncate text-xs text-white/80">{{ $sw['chat_hours'] ?: 'We usually reply within a few minutes' }}</p>
            </div>
            <button type="button" @click="open = false" class="rounded-lg p-1.5 hover:bg-white/15" aria-label="Close chat">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </header>

        <div x-ref="log" class="flex-1 space-y-2 overflow-y-auto bg-slate-50 px-3 py-4 text-sm" aria-live="polite">
            <template x-if="!messages.length">
                <div class="rounded-xl bg-white p-3 text-slate-600 shadow-xs">{{ $sw['chat_greeting'] ?: 'Hi! How can we help?' }}<p class="mt-1 text-xs text-slate-400">{{ $sw['chat_offline_message'] }}</p></div>
            </template>
            <template x-for="m in messages" :key="m.id">
                <div :class="m.sender === 'visitor' ? 'flex justify-end' : (m.sender === 'system' ? 'flex justify-center' : 'flex justify-start')">
                    <div :class="m.sender === 'visitor' ? 'bg-[var(--brand)] text-white rounded-2xl rounded-br-md' : (m.sender === 'system' ? 'bg-transparent text-slate-500 text-xs text-center' : 'bg-white text-slate-800 rounded-2xl rounded-bl-md shadow-xs')"
                         class="max-w-[85%] whitespace-pre-line break-words px-3 py-2">
                        <span x-show="m.sender === 'agent'" class="mb-0.5 block text-[11px] font-semibold text-slate-500" x-text="m.agent"></span>
                        <span x-text="m.body"></span>
                        <span x-show="m.sender !== 'system'" class="mt-0.5 block text-right text-[10px] opacity-60" x-text="time(m.at)"></span>
                    </div>
                </div>
            </template>
        </div>

        <template x-if="guest && !guestsAllowed">
            <div class="border-t border-slate-100 p-4 text-center text-sm text-slate-600">Please <a :href="login" class="font-semibold underline">sign in</a> to chat with us.</div>
        </template>
        <form x-show="!guest || guestsAllowed" @submit.prevent="send()" class="space-y-2 border-t border-slate-100 p-3">
            <template x-if="needsDetails">
                <div class="grid grid-cols-2 gap-2">
                    <input x-model="name" maxlength="120" placeholder="Your name" aria-label="Your name" class="rounded-lg border-slate-300 text-sm">
                    <input x-model="email" type="email" maxlength="254" placeholder="Email (optional)" aria-label="Email" class="rounded-lg border-slate-300 text-sm">
                </div>
            </template>
            <div class="flex items-end gap-2">
                <textarea x-model="body" rows="1" maxlength="2000" placeholder="Type a message…" aria-label="Message"
                          @keydown.enter.prevent="if (!$event.shiftKey) send(); else body += '\n'"
                          class="max-h-28 min-h-10 flex-1 resize-none rounded-xl border-slate-300 text-sm"></textarea>
                <button class="grid size-10 shrink-0 place-items-center rounded-xl text-white disabled:opacity-50" style="background: var(--brand)" :disabled="sending || !body.trim()" aria-label="Send">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 12l16-8-6 16-2-7z"/></svg>
                </button>
            </div>
            <p x-show="error" x-text="error" class="text-xs text-rose-600"></p>
        </form>
    </section>
    @endif

    <div class="flex items-center gap-3 {{ $sw['position'] === 'left' ? 'flex-row-reverse' : '' }}">
        @if ($wa)
            <a href="{{ $wa }}" target="_blank" rel="noopener" class="group flex items-center gap-2 rounded-full bg-[#1f9d55] py-3 pl-3 pr-3 text-white shadow-lg hover:bg-[#198548] sm:pr-4" aria-label="{{ $sw['whatsapp_label'] }}">
                <svg class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 01-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.3 3 3 0 00-.9 2.2 5.2 5.2 0 001.1 2.7 11.8 11.8 0 004.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 001.8-1.3 2.2 2.2 0 00.2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg>
                <span class="hidden text-sm font-semibold sm:inline">{{ $sw['whatsapp_label'] }}</span>
            </a>
        @endif
        @if ($sw['chat_enabled'])
            <button type="button" @click="toggle()" class="relative grid size-14 place-items-center rounded-full text-white shadow-lg hover:opacity-95" style="background: var(--brand)" :aria-expanded="open" aria-label="Open live chat">
                <svg x-show="!open" class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/></svg>
                <svg x-show="open" x-cloak class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                <span x-show="unread && !open" x-cloak class="absolute -right-0.5 -top-0.5 size-4 rounded-full border-2 border-white bg-rose-500"></span>
            </button>
        @endif
    </div>
</div>
@once
<script>
function supportChat(cfg) {
    return {
        open: false, messages: [], body: '', name: '', email: '', error: '', sending: false, needsDetails: cfg.guest, unread: false,
        guest: cfg.guest, guestsAllowed: cfg.guestsAllowed, login: cfg.login, timer: null,
        get last() { return this.messages.length ? this.messages[this.messages.length - 1].id : 0; },
        init() { this.fetch(); setInterval(() => { if (!this.open) this.fetch(true); }, 45000); },
        toggle() { this.open = !this.open; if (this.open) { this.unread = false; this.fetch(); this.timer = setInterval(() => this.fetch(), 4000); this.$nextTick(() => this.scroll()); } else { clearInterval(this.timer); } },
        time(iso) { return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); },
        scroll() { const l = this.$refs.log; if (l) l.scrollTop = l.scrollHeight; },
        add(list, background) { const fresh = list.filter(m => !this.messages.some(x => x.id === m.id)); if (!fresh.length) return; this.messages.push(...fresh); if (background && fresh.some(m => m.sender === 'agent')) this.unread = true; this.$nextTick(() => this.scroll()); },
        fetch(background = false) {
            window.fetch(cfg.show + '?after=' + this.last, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(r => r.ok ? r.json() : null).then(d => { if (!d) return; this.needsDetails = d.needs_details; this.add(d.messages, background); }).catch(() => {});
        },
        send() {
            const text = this.body.trim(); if (!text || this.sending) return;
            this.sending = true; this.error = '';
            window.fetch(cfg.store, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ body: text, name: this.name || null, email: this.email || null, after: this.last }) })
                .then(async r => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message || d.error?.message || 'Message not sent. Please try again.'); return d; })
                .then(d => { this.body = ''; this.needsDetails = false; this.add(d.messages); })
                .catch(e => { this.error = e.message; })
                .finally(() => { this.sending = false; });
        },
    };
}
</script>
@endonce
@endif
