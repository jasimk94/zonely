{{-- Shared inbox viewer. Requires $inbox, $messages, $pollUrl, $messageRoute (closure: public_id => url) --}}
<div x-data="inboxPoller(@js($pollUrl), @js(\App\Http\Resources\EmailMessageResource::collection($messages)->resolve()))" class="card">
    <div class="card-header">
        <div class="min-w-0">
            <p class="text-xs uppercase tracking-wide text-slate-400">Your address</p>
            <div class="mt-1 flex items-center gap-2"><span class="truncate font-mono text-lg font-semibold text-slate-900">{{ $inbox->address }}</span><button type="button" class="btn-secondary btn-sm" data-copy="{{ $inbox->address }}">Copy</button></div>
            <p class="mt-1 text-xs text-slate-500">Receive-only · @if ($inbox->isLive()) expires {{ $inbox->expires_at->diffForHumans() }} ({{ $inbox->expires_at->toDayDateTimeString() }}) @else <span class="text-rose-600">expired</span> @endif</p>
        </div>
        <button type="button" @click="refresh()" class="btn-secondary btn-sm"><span x-show="!loading">Refresh</span><span x-show="loading" x-cloak>Checking…</span></button>
    </div>
    <template x-if="messages.length === 0">
        <x-empty title="Waiting for messages" text="New mail appears here automatically. This page checks every few seconds." />
    </template>
    <ul class="divide-y divide-slate-100" x-show="messages.length > 0">
        <template x-for="m in messages" :key="m.id">
            <li>
                <a :href="'{{ $messageBase }}/' + m.id" class="flex gap-3 px-5 py-4 no-underline hover:bg-slate-50">
                    <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="m.is_read ? 'bg-transparent' : 'bg-brand'"></span>
                    <span class="min-w-0 flex-1">
                        <span class="flex justify-between gap-3"><span class="truncate text-sm font-medium text-slate-900" x-text="m.from_name || m.from"></span><span class="shrink-0 text-xs text-slate-500" x-text="new Date(m.received_at).toLocaleTimeString()"></span></span>
                        <span class="block truncate text-sm text-slate-700" x-text="m.subject || '(no subject)'"></span>
                        <span class="block truncate text-xs text-slate-500" x-text="m.preview"></span>
                    </span>
                </a>
            </li>
        </template>
    </ul>
</div>
