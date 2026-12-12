@extends('layouts.webmail')
@section('title', $title)
@php
    $labelHex = ['slate' => '#64748b', 'red' => '#e11d48', 'amber' => '#d97706', 'emerald' => '#059669', 'sky' => '#0284c7', 'violet' => '#7c3aed', 'pink' => '#db2777'];
    $inTrash = $view === 'trash';
    $inSpam = $view === 'spam';
@endphp
@section('content')
<form method="POST" action="{{ route('webmail.actions') }}" id="bulk"
      x-data="{ ids: [], all: false, toggleAll(e) { this.ids = e.target.checked ? [...document.querySelectorAll('[data-id]')].map(i => i.value) : []; } }">
    @csrf
    <input type="hidden" name="return" value="{{ request()->fullUrl() }}">
    <input type="hidden" name="label" x-ref="label">

    {{-- Toolbar --}}
    <div class="sticky top-0 z-10 flex flex-wrap items-center gap-1 rounded-t-2xl border-b border-slate-100 bg-white px-3 py-2">
        <label class="grid size-9 place-items-center rounded-lg hover:bg-slate-100" title="Select all">
            <input type="checkbox" class="rounded border-slate-300" @change="toggleAll($event)" :checked="ids.length && ids.length === document.querySelectorAll('[data-id]').length" aria-label="Select all">
        </label>
        <a href="{{ request()->fullUrl() }}" class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100" title="Refresh">
            <svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 11a8 8 0 10-2.3 5.7M20 4v7h-7"/></svg>
        </a>

        <div x-show="ids.length" x-cloak class="flex flex-wrap items-center gap-1">
            @php
                $btn = 'grid size-9 place-items-center rounded-lg text-slate-600 hover:bg-slate-100';
                $actions = $inTrash
                    ? [['restore', 'Restore', 'M4 10h11a5 5 0 010 10H9M4 10l4-4M4 10l4 4'], ['delete_forever', 'Delete forever', 'M5 7h14M6 7l1 13h10l1-13M9 7V4h6v3M10 11l4 4M14 11l-4 4']]
                    : ($inSpam
                        ? [['not_spam', 'Not spam', 'M5 12l5 5 9-10'], ['trash', 'Delete', 'M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3']]
                        : [['archive', 'Archive', 'M4 5h16v4H4zM6 9v10h12V9M10 13h4'], ['spam', 'Report spam', 'M12 3l9 16H3zM12 10v4M12 17h.01'], ['trash', 'Delete', 'M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3']]);
            @endphp
            @foreach ($actions as [$a, $t, $icon])
                <button name="action" value="{{ $a }}" class="{{ $btn }}" title="{{ $t }}" aria-label="{{ $t }}"
                        @if ($a === 'delete_forever') onclick="return confirm('Delete the selected messages forever? This cannot be undone.')" @endif>
                    <svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                </button>
            @endforeach
            <span class="mx-1 h-5 w-px bg-slate-200"></span>
            <button name="action" value="read" class="{{ $btn }}" title="Mark as read" aria-label="Mark as read"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 9l9-6 9 6v11H3z"/><path d="M3 9l9 6 9-6"/></svg></button>
            <button name="action" value="unread" class="{{ $btn }}" title="Mark as unread" aria-label="Mark as unread"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg></button>

            <div class="relative" x-data="{ more: false }">
                <button type="button" @click="more = !more" class="{{ $btn }}" title="More" aria-label="More actions"><svg class="size-[18px]" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg></button>
                <div x-show="more" x-cloak @click.outside="more = false" class="absolute left-0 z-20 mt-1 w-56 rounded-xl border border-slate-200 bg-white p-1.5 text-sm shadow-lg">
                    <button name="action" value="star" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50">Add star</button>
                    <button name="action" value="unstar" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50">Remove star</button>
                    <button name="action" value="important" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50">Mark as important</button>
                    <button name="action" value="unimportant" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50">Mark as not important</button>
                    @if (! in_array($view, ['inbox', 'trash', 'spam', 'drafts'], true))
                        <button name="action" value="inbox" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-slate-50">Move to Inbox</button>
                    @endif
                    @if ($labels->isNotEmpty())
                        <div class="my-1 border-t border-slate-100"></div>
                        <div class="px-3 py-1 text-xs font-semibold uppercase tracking-wide text-slate-400">Apply label</div>
                        @foreach ($labels as $l)
                            <button name="action" value="label" @click="$refs.label.value = '{{ $l->public_id }}'" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left hover:bg-slate-50">
                                <span class="size-2.5 rounded-sm" style="background: {{ $labelHex[$l->color] ?? '#64748b' }}"></span>{{ $l->name }}
                            </button>
                        @endforeach
                        @if ($label)
                            <button name="action" value="unlabel" @click="$refs.label.value = '{{ $label->public_id }}'" class="block w-full rounded-lg px-3 py-2 text-left text-rose-600 hover:bg-rose-50">Remove “{{ $label->name }}”</button>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        <div class="ml-auto flex items-center gap-2 text-xs text-slate-500">
            <a href="{{ request()->fullUrlWithQuery(['filter' => request('filter') === 'unread' ? null : 'unread', 'page' => null]) }}"
               @class(['rounded-full border px-2.5 py-1', 'border-slate-800 bg-slate-800 text-white' => request('filter') === 'unread', 'border-slate-200 hover:bg-slate-50' => request('filter') !== 'unread'])>Unread</a>
            @if ($messages->total())
                <span class="hidden sm:inline">{{ $messages->firstItem() }}–{{ $messages->lastItem() }} of {{ number_format($messages->total()) }}</span>
                @if ($messages->previousPageUrl())<a href="{{ $messages->previousPageUrl() }}" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100" aria-label="Newer">‹</a>@endif
                @if ($messages->nextPageUrl())<a href="{{ $messages->nextPageUrl() }}" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100" aria-label="Older">›</a>@endif
            @endif
        </div>
    </div>

    <div class="flex items-center justify-between px-4 pb-1 pt-3">
        <h1 class="flex items-center gap-2 text-lg font-semibold text-slate-900">
            @if ($label)<span class="size-3 rounded-sm" style="background: {{ $labelHex[$label->color] ?? '#64748b' }}"></span>@endif
            {{ $title }}
            @if ($search !== '')<span class="text-sm font-normal text-slate-500">for “{{ $search }}”</span>@endif
        </h1>
        @if ($label)
            <button form="delete-label" class="text-xs text-slate-500 hover:text-rose-600" onclick="return confirm('Delete this label? Messages are kept.')">Delete label</button>
        @endif
    </div>

    @if (($inTrash || $inSpam) && $messages->total())
        <div class="mx-4 mb-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">
            <span>{{ $inTrash ? 'Messages in Trash' : 'Messages in Spam' }} are kept until you delete them.</span>
            <button form="empty-folder" class="font-semibold text-rose-600 hover:underline" onclick="return confirm('Permanently delete all messages in {{ $inTrash ? 'Trash' : 'Spam' }}?')">Empty {{ $inTrash ? 'Trash' : 'Spam' }} now</button>
        </div>
    @endif

    {{-- Message rows --}}
    <ul class="divide-y divide-slate-100" role="list">
        @forelse ($messages as $m)
            @php
                $who = $m->counterpart();
                $date = $m->date();
                $dateLabel = $date ? ($date->isToday() ? $date->format('g:i A') : ($date->isCurrentYear() ? $date->format('M j') : $date->format('n/j/y'))) : '';
                $href = $m->folder === 'drafts' ? route('webmail.compose', ['draft' => $m->public_id]) : route('webmail.show', $m);
            @endphp
            <li @class(['group relative flex items-center gap-1 px-2 py-1.5 sm:gap-2 sm:px-3 hover:z-[1] hover:shadow-[inset_1px_0_0_#e2e8f0,inset_-1px_0_0_#e2e8f0,0_1px_3px_rgba(15,23,42,.12)]', 'bg-white' => ! $m->is_read, 'bg-slate-50/70' => $m->is_read])
                :class="ids.includes('{{ $m->public_id }}') && '!bg-sky-50'">
                <label class="grid size-9 shrink-0 place-items-center"><input type="checkbox" name="ids[]" value="{{ $m->public_id }}" data-id x-model="ids" class="rounded border-slate-300" aria-label="Select message"></label>
                <button type="button" class="hidden size-9 shrink-0 place-items-center sm:grid" title="{{ $m->is_starred ? 'Starred' : 'Not starred' }}"
                        x-data="{ on: {{ $m->is_starred ? 'true' : 'false' }} }"
                        @click="fetch('{{ route('webmail.star', $m) }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } }).then(r => r.json()).then(d => on = d.starred)">
                    <svg class="size-[18px]" :class="on ? 'fill-amber-400 text-amber-400' : 'fill-none text-slate-300 group-hover:text-slate-400'" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></svg>
                </button>
                <a href="{{ $href }}" class="flex min-w-0 flex-1 flex-col gap-0.5 py-1 sm:flex-row sm:items-center sm:gap-4">
                    <span @class(['flex shrink-0 items-center gap-1.5 truncate text-sm sm:w-48', 'font-semibold text-slate-900' => ! $m->is_read, 'text-slate-700' => $m->is_read])>
                        @if ($m->is_important)<svg class="size-3.5 shrink-0 text-amber-500" fill="currentColor" viewBox="0 0 24 24"><path d="M4 6h11l5 6-5 6H4l4-6z"/></svg>@endif
                        @if ($m->folder === 'drafts')<span class="text-rose-600">Draft</span>@endif
                        <span class="truncate">{{ $who }}</span>
                    </span>
                    <span class="flex min-w-0 flex-1 items-center gap-1.5 text-sm">
                        @if (in_array($view, ['all', 'starred', 'important', 'label'], true) && $m->folder !== 'inbox')
                            <span class="shrink-0 rounded bg-slate-100 px-1.5 text-[11px] text-slate-600">{{ ucfirst($m->folder) }}</span>
                        @endif
                        @foreach ($m->labels as $l)
                            <span class="shrink-0 rounded px-1.5 text-[11px] font-medium text-white" style="background: {{ $labelHex[$l->color] ?? '#64748b' }}">{{ $l->name }}</span>
                        @endforeach
                        <span @class(['truncate', 'font-semibold text-slate-900' => ! $m->is_read, 'text-slate-800' => $m->is_read])>{{ $m->subject ?: '(no subject)' }}</span>
                        <span class="hidden truncate text-slate-500 md:inline">— {{ $m->snippet }}</span>
                    </span>
                </a>
                <span class="flex shrink-0 items-center gap-1.5 pr-1 text-xs">
                    @if ($m->has_attachments)<svg class="size-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-label="Has attachment"><path d="M21 11l-8.5 8.5a5 5 0 01-7-7L14 4a3.5 3.5 0 015 5l-8.5 8.5a2 2 0 01-3-3L15 7"/></svg>@endif
                    @if ($m->delivery_status === 'failed')<span class="rounded bg-rose-100 px-1.5 text-[11px] font-medium text-rose-700">Not delivered</span>@endif
                    <span @class(['w-14 text-right', 'font-semibold text-slate-900' => ! $m->is_read, 'text-slate-500' => $m->is_read])>{{ $dateLabel }}</span>
                </span>
            </li>
        @empty
            <li class="flex flex-col items-center px-4 py-20 text-center">
                <svg class="size-12 text-slate-300" fill="none" stroke="currentColor" stroke-width="1.4" viewBox="0 0 24 24"><path d="M3 13h4l2 3h6l2-3h4M5 5h14l2 8v6H3v-6z"/></svg>
                <p class="mt-3 text-sm font-medium text-slate-700">{{ $search !== '' ? 'No messages matched your search.' : 'Nothing here.' }}</p>
                @if ($view === 'inbox' && $search === '')
                    <p class="mt-1 text-xs text-slate-500">New messages to {{ $box->address }} will appear here.</p>
                @endif
            </li>
        @endforelse
    </ul>

    @if ($messages->hasPages())
        <div class="border-t border-slate-100 px-4 py-3">{{ $messages->links() }}</div>
    @endif
</form>

@if ($inTrash || $inSpam)
    <form method="POST" action="{{ route('webmail.empty', $view) }}" id="empty-folder">@csrf</form>
@endif
@if ($label)
    <form method="POST" action="{{ route('webmail.labels.destroy', $label) }}" id="delete-label">@csrf @method('DELETE')</form>
@endif
@endsection
