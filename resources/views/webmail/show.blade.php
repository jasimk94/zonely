@extends('layouts.webmail')
@section('title', $message->subject ?: '(no subject)')
@php
    $labelHex = ['slate' => '#64748b', 'red' => '#e11d48', 'amber' => '#d97706', 'emerald' => '#059669', 'sky' => '#0284c7', 'violet' => '#7c3aed', 'pink' => '#db2777'];
    $btn = 'grid size-9 place-items-center rounded-lg text-slate-600 hover:bg-slate-100';
    $back = in_array($message->folder, ['inbox', 'sent', 'spam', 'trash', 'archive'], true) ? $message->folder : 'inbox';
    $fmtSize = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(1, (int) round($b / 1024)).' KB';
@endphp
@section('content')
<form method="POST" action="{{ route('webmail.actions') }}" x-data>
    @csrf
    <input type="hidden" name="ids[]" value="{{ $message->public_id }}">
    <input type="hidden" name="label" x-ref="label">
    <input type="hidden" name="return" value="{{ url()->current() }}">
    <div class="sticky top-0 z-10 flex flex-wrap items-center gap-1 rounded-t-2xl border-b border-slate-100 bg-white px-3 py-2">
        <a href="{{ route('webmail.folder', $back) }}" class="{{ $btn }}" title="Back" aria-label="Back to {{ $back }}">
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
        </a>
        @if ($message->folder === 'trash')
            <button name="action" value="restore" class="{{ $btn }}" title="Restore" aria-label="Restore"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 10h11a5 5 0 010 10H9M4 10l4-4M4 10l4 4"/></svg></button>
            <button name="action" value="delete_forever" onclick="return confirm('Delete this message forever?')" class="{{ $btn }}" title="Delete forever" aria-label="Delete forever"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M5 7h14M6 7l1 13h10l1-13M9 7V4h6v3M10 11l4 4M14 11l-4 4"/></svg></button>
        @elseif ($message->folder === 'spam')
            <button name="action" value="not_spam" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-50">Not spam</button>
            <button name="action" value="trash" class="{{ $btn }}" title="Delete" aria-label="Delete"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button>
        @else
            @if ($message->folder !== 'archive')
                <button name="action" value="archive" class="{{ $btn }}" title="Archive" aria-label="Archive"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 5h16v4H4zM6 9v10h12V9M10 13h4"/></svg></button>
            @else
                <button name="action" value="inbox" class="{{ $btn }}" title="Move to Inbox" aria-label="Move to Inbox"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 13h4l2 3h6l2-3h4M5 5h14l2 8v6H3v-6z"/></svg></button>
            @endif
            @if ($message->folder !== 'sent')
                <button name="action" value="spam" class="{{ $btn }}" title="Report spam" aria-label="Report spam"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M12 3l9 16H3zM12 10v4M12 17h.01"/></svg></button>
            @endif
            <button name="action" value="trash" class="{{ $btn }}" title="Delete" aria-label="Delete"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button>
        @endif
        <span class="mx-1 h-5 w-px bg-slate-200"></span>
        <button name="action" value="unread" class="{{ $btn }}" title="Mark as unread" aria-label="Mark as unread"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg></button>
        <button name="action" value="{{ $message->is_important ? 'unimportant' : 'important' }}" class="{{ $btn }}" title="{{ $message->is_important ? 'Mark not important' : 'Mark important' }}" aria-label="Toggle important">
            <svg class="size-[18px] {{ $message->is_important ? 'fill-amber-400 text-amber-500' : '' }}" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 6h11l5 6-5 6H4l4-6z"/></svg>
        </button>
        @if ($labels->isNotEmpty())
            <div class="relative" x-data="{ open: false }">
                <button type="button" @click="open = !open" class="{{ $btn }}" title="Labels" aria-label="Labels"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/></svg></button>
                <div x-show="open" x-cloak @click.outside="open = false" class="absolute left-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white p-1.5 text-sm shadow-lg">
                    @foreach ($labels as $l)
                        @php $has = $message->labels->contains('id', $l->id); @endphp
                        <button name="action" value="{{ $has ? 'unlabel' : 'label' }}" @click="$refs.label.value = '{{ $l->public_id }}'" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left hover:bg-slate-50">
                            <span class="size-2.5 rounded-sm" style="background: {{ $labelHex[$l->color] ?? '#64748b' }}"></span>
                            <span class="flex-1">{{ $l->name }}</span>
                            @if ($has)<svg class="size-4 text-slate-700" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M5 12l5 5 9-10"/></svg>@endif
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</form>

<div class="px-4 pb-8 pt-5 sm:px-8">
    <div class="flex flex-wrap items-start gap-3">
        <h1 class="min-w-0 flex-1 text-xl font-semibold text-slate-900 sm:text-2xl">{{ $message->subject ?: '(no subject)' }}</h1>
        <div class="flex flex-wrap gap-1.5 pt-1">
            <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ ucfirst($message->folder) }}</span>
            @foreach ($message->labels as $l)
                <span class="rounded px-2 py-0.5 text-xs font-medium text-white" style="background: {{ $labelHex[$l->color] ?? '#64748b' }}">{{ $l->name }}</span>
            @endforeach
        </div>
    </div>

    {{-- Earlier messages in the conversation (collapsed) --}}
    @foreach ($thread->filter(fn ($t) => $t->date() <= $message->date()) as $t)
        <details class="mt-4 rounded-xl border border-slate-200">
            <summary class="flex cursor-pointer list-none items-center gap-3 px-4 py-3 text-sm">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-200 text-xs font-semibold uppercase text-slate-700">{{ mb_substr($t->from_name ?: $t->from_address, 0, 1) }}</span>
                <span class="w-40 shrink-0 truncate font-medium text-slate-800">{{ $t->from_name ?: $t->from_address }}</span>
                <span class="min-w-0 flex-1 truncate text-slate-500">{{ $t->snippet }}</span>
                <span class="shrink-0 text-xs text-slate-500">{{ $t->date()?->format('M j, g:i A') }}</span>
            </summary>
            <div class="border-t border-slate-100 px-4 py-3"><a href="{{ route('webmail.show', $t) }}" class="text-xs font-medium text-slate-600 underline">Open this message</a>
                <div class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ \Illuminate\Support\Str::limit((string) $t->body_text, 1200) }}</div>
            </div>
        </details>
    @endforeach

    {{-- The message --}}
    <article class="mt-5">
        <div class="flex flex-wrap items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-full text-sm font-semibold uppercase text-white" style="background: var(--brand)">{{ mb_substr($message->from_name ?: $message->from_address, 0, 1) }}</span>
            <div class="min-w-0 flex-1 text-sm" x-data="{ details: false }">
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <span class="font-semibold text-slate-900">{{ $message->from_name ?: $message->from_address }}</span>
                    @if ($message->from_name)<span class="text-xs text-slate-500">&lt;{{ $message->from_address }}&gt;</span>@endif
                </div>
                <button type="button" @click="details = !details" class="text-xs text-slate-500 hover:text-slate-700">to {{ collect($message->to ?? [])->pluck('address')->implode(', ') ?: 'undisclosed recipients' }} ▾</button>
                <dl x-show="details" x-cloak class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 rounded-lg border border-slate-200 p-3 text-xs text-slate-600">
                    <dt class="text-slate-400">from</dt><dd class="break-all">{{ \App\Models\MailMessage::addressLine([['name' => $message->from_name, 'address' => $message->from_address]]) }}</dd>
                    @if ($message->reply_to)<dt class="text-slate-400">reply-to</dt><dd class="break-all">{{ $message->reply_to }}</dd>@endif
                    <dt class="text-slate-400">to</dt><dd class="break-all">{{ \App\Models\MailMessage::addressLine($message->to) ?: '—' }}</dd>
                    @if ($message->cc)<dt class="text-slate-400">cc</dt><dd class="break-all">{{ \App\Models\MailMessage::addressLine($message->cc) }}</dd>@endif
                    @if ($message->bcc && $message->folder === 'sent')<dt class="text-slate-400">bcc</dt><dd class="break-all">{{ \App\Models\MailMessage::addressLine($message->bcc) }}</dd>@endif
                    <dt class="text-slate-400">date</dt><dd>{{ $message->date()?->toDayDateTimeString() }}</dd>
                    <dt class="text-slate-400">size</dt><dd>{{ $fmtSize((int) $message->size_bytes) }}</dd>
                </dl>
            </div>
            <div class="flex items-center gap-1 text-xs text-slate-500">
                <span>{{ $message->date()?->format('M j, Y, g:i A') }}</span>
                <a href="{{ route('webmail.compose', ['reply' => $message->public_id]) }}" class="{{ $btn }}" title="Reply" aria-label="Reply"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M10 8L4 13l6 5M4 13h10a6 6 0 016 6"/></svg></a>
            </div>
        </div>

        @if ($message->delivery_status === 'failed')
            <div class="mt-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">This message was not delivered: {{ $message->delivery_error }}</div>
        @elseif ($message->folder === 'spam')
            <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">This message is in Spam. Links and images from unknown senders can be unsafe.</div>
        @endif

        <div class="mt-5 sm:pl-[52px]">
            <iframe src="{{ route('webmail.body', $message) }}" title="Message body" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                    class="block w-full border-0" style="min-height: 120px" loading="lazy"
                    onload="try { this.style.height = (this.contentDocument.documentElement.scrollHeight + 8) + 'px' } catch (e) { this.style.height = '480px' }"></iframe>

            @if ($message->attachments->isNotEmpty())
                <div class="mt-6 border-t border-slate-100 pt-4">
                    <p class="mb-3 text-sm font-medium text-slate-700">{{ $message->attachments->count() }} {{ \Illuminate\Support\Str::plural('attachment', $message->attachments->count()) }}</p>
                    <div class="flex flex-wrap gap-3">
                        @foreach ($message->attachments as $a)
                            @php $isImg = str_starts_with($a->mime_type, 'image/') && $a->mime_type !== 'image/svg+xml'; @endphp
                            <div class="w-44 overflow-hidden rounded-xl border border-slate-200">
                                <div class="grid h-24 place-items-center bg-slate-50">
                                    @if ($isImg)
                                        <img src="{{ route('webmail.attachment', [$a, 'inline' => 1]) }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        <span class="rounded bg-slate-200 px-2 py-1 text-xs font-semibold uppercase text-slate-600">{{ pathinfo($a->filename, PATHINFO_EXTENSION) ?: 'file' }}</span>
                                    @endif
                                </div>
                                <div class="flex items-center gap-2 px-3 py-2">
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-xs font-medium text-slate-800" title="{{ $a->filename }}">{{ $a->filename }}</div>
                                        <div class="text-[11px] text-slate-500">{{ $fmtSize((int) $a->size_bytes) }}</div>
                                    </div>
                                    <a href="{{ route('webmail.attachment', $a) }}" class="rounded p-1 text-slate-500 hover:bg-slate-100" title="Download" aria-label="Download {{ $a->filename }}">
                                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="mt-8 flex flex-wrap gap-2">
                <a href="{{ route('webmail.compose', ['reply' => $message->public_id]) }}" class="inline-flex items-center gap-2 rounded-full border border-slate-300 px-5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10 8L4 13l6 5M4 13h10a6 6 0 016 6"/></svg>Reply</a>
                @if (count($message->cc ?? []) + count($message->to ?? []) > 1)
                    <a href="{{ route('webmail.compose', ['reply' => $message->public_id, 'all' => 1]) }}" class="inline-flex items-center gap-2 rounded-full border border-slate-300 px-5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M13 8l-6 5 6 5M8 8l-6 5 6 5M7 13h7a6 6 0 016 6"/></svg>Reply all</a>
                @endif
                <a href="{{ route('webmail.compose', ['forward' => $message->public_id]) }}" class="inline-flex items-center gap-2 rounded-full border border-slate-300 px-5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 8l6 5-6 5M20 13H10a6 6 0 00-6 6"/></svg>Forward</a>
            </div>
        </div>
    </article>

    {{-- Later replies in the conversation --}}
    @foreach ($thread->filter(fn ($t) => $t->date() > $message->date()) as $t)
        <a href="{{ route('webmail.show', $t) }}" class="mt-4 flex items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm hover:bg-slate-50">
            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-200 text-xs font-semibold uppercase text-slate-700">{{ mb_substr($t->from_name ?: $t->from_address, 0, 1) }}</span>
            <span class="w-40 shrink-0 truncate font-medium text-slate-800">{{ $t->from_name ?: $t->from_address }}</span>
            <span class="min-w-0 flex-1 truncate text-slate-500">{{ $t->snippet }}</span>
            <span class="shrink-0 text-xs text-slate-500">{{ $t->date()?->format('M j, g:i A') }}</span>
        </a>
    @endforeach
</div>
@endsection
