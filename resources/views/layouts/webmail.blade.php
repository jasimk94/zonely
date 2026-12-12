@php
    $labelHex = ['slate' => '#64748b', 'red' => '#e11d48', 'amber' => '#d97706', 'emerald' => '#059669', 'sky' => '#0284c7', 'violet' => '#7c3aed', 'pink' => '#db2777'];
    $nav = [
        ['inbox', 'Inbox', 'M3 13h4l2 3h6l2-3h4M5 5h14l2 8v6H3v-6z', $counts['inbox'] ?? 0],
        ['starred', 'Starred', 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z', $counts['starred'] ?? 0],
        ['important', 'Important', 'M4 6h11l5 6-5 6H4l4-6z', 0],
        ['sent', 'Sent', 'M4 12l16-8-6 16-2-7z', 0],
        ['drafts', 'Drafts', 'M5 4h10l4 4v12H5zM9 13h6M9 17h4', $counts['drafts'] ?? 0],
        ['all', 'All mail', 'M4 6h16M4 12h16M4 18h16', 0],
        ['archive', 'Archive', 'M4 5h16v4H4zM6 9v10h12V9M10 13h4', 0],
        ['spam', 'Spam', 'M12 3l9 16H3zM12 10v4M12 17h.01', $counts['spam'] ?? 0],
        ['trash', 'Trash', 'M5 7h14M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3', 0],
    ];
    $current = $view ?? 'inbox';
    $quotaBytes = max(1, (int) $box->quota_mb) * 1024 * 1024;
    $pct = min(100, (int) round(($usedBytes ?? 0) / $quotaBytes * 100));
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.head')
    <meta name="robots" content="noindex">
</head>
<body class="h-full bg-slate-100 text-slate-800 antialiased" x-data="{ drawer: false }">
<div class="flex h-full flex-col">
    {{-- Top bar --}}
    <header class="flex h-16 shrink-0 items-center gap-3 border-b border-slate-200 bg-white px-3 sm:px-5">
        <button type="button" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="drawer = true" aria-label="Open folders">
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <a href="{{ route('webmail.folder', 'inbox') }}" class="flex items-center gap-2 font-semibold text-slate-900">
            <span class="grid size-8 place-items-center rounded-lg text-white" style="background: var(--brand)">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg>
            </span>
            <span class="hidden sm:inline">{{ $brand['name'] }} Mail</span>
        </a>
        <form method="GET" action="{{ isset($label) && $label ? route('webmail.label', $label) : route('webmail.folder', in_array($current, ['inbox','starred','important','sent','drafts','all','archive','spam','trash'], true) ? $current : 'all') }}" class="mx-auto w-full max-w-2xl" role="search">
            <label class="relative block">
                <span class="sr-only">Search mail</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="search" name="q" value="{{ $search ?? '' }}" placeholder="Search mail — try from:, subject:, has:attachment, is:unread"
                       class="w-full rounded-full border-0 bg-slate-100 py-2.5 pl-10 pr-4 text-sm placeholder:text-slate-400 focus:bg-white focus:ring-2 focus:ring-[var(--brand)]">
            </label>
        </form>
        <div class="relative" x-data="{ open: false }">
            <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-full p-1 pr-2 hover:bg-slate-100" aria-label="Account menu">
                <span class="grid size-8 place-items-center rounded-full bg-slate-800 text-sm font-semibold uppercase text-white">{{ mb_substr($box->fromName(), 0, 1) }}</span>
                <span class="hidden max-w-48 truncate text-sm text-slate-600 md:inline">{{ $box->address }}</span>
            </button>
            <div x-show="open" x-cloak @click.outside="open = false" x-transition class="absolute right-0 z-40 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                <div class="px-3 py-2">
                    <div class="truncate text-sm font-medium text-slate-900">{{ $box->fromName() }}</div>
                    <div class="truncate text-xs text-slate-500">{{ $box->address }}</div>
                </div>
                <a href="{{ route('webmail.settings') }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-slate-50">Account settings</a>
                @if (auth('web')->check())
                    <a href="{{ route('dashboard.mail') }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-slate-50">Back to dashboard</a>
                @endif
                <form method="POST" action="{{ route('webmail.logout') }}">@csrf
                    <button class="block w-full rounded-lg px-3 py-2 text-left text-sm text-rose-600 hover:bg-rose-50">Sign out of mail</button>
                </form>
            </div>
        </div>
    </header>

    <div class="flex min-h-0 flex-1">
        {{-- Drawer backdrop (mobile) --}}
        <div x-show="drawer" x-cloak @click="drawer = false" class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"></div>

        {{-- Sidebar --}}
        <aside :class="drawer ? 'translate-x-0' : '-translate-x-full'"
               class="fixed inset-y-0 left-0 z-40 flex w-72 flex-col bg-white p-3 shadow-xl transition-transform lg:static lg:z-auto lg:w-64 lg:translate-x-0 lg:bg-transparent lg:shadow-none">
            <a href="{{ route('webmail.compose') }}" class="mb-4 inline-flex items-center gap-3 self-start rounded-2xl px-5 py-3.5 text-sm font-semibold text-white shadow-sm hover:opacity-95" style="background: var(--brand)">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/></svg>
                Compose
            </a>
            <nav class="flex-1 space-y-0.5 overflow-y-auto" aria-label="Folders">
                @foreach ($nav as [$key, $name, $icon, $count])
                    @php $active = $current === $key && empty($label); @endphp
                    <a href="{{ route('webmail.folder', $key) }}" @class([
                        'flex items-center gap-3 rounded-r-full rounded-l-lg px-3 py-2 text-sm',
                        'bg-[color-mix(in_srgb,var(--brand)_14%,white)] font-semibold text-slate-900' => $active,
                        'text-slate-600 hover:bg-slate-200/60' => ! $active,
                    ])>
                        <svg class="size-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        <span class="flex-1">{{ $name }}</span>
                        @if ($count > 0)<span class="text-xs font-semibold" data-count="{{ $key }}">{{ $count }}</span>@endif
                    </a>
                @endforeach

                <div class="mt-5 flex items-center justify-between px-3 pb-1" x-data="{ add: {{ $errors->has('name') ? 'true' : 'false' }} }">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Labels</span>
                    <button type="button" @click="add = !add" class="rounded p-1 text-slate-500 hover:bg-slate-200" aria-label="Create label">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                    </button>
                    <template x-teleport="body">
                        <div x-show="add" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-slate-900/40 p-4" @keydown.escape.window="add = false">
                            <form method="POST" action="{{ route('webmail.labels.store') }}" class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl" @click.outside="add = false">@csrf
                                <h2 class="text-base font-semibold text-slate-900">New label</h2>
                                <input name="name" maxlength="40" required placeholder="Label name" value="{{ old('name') }}" class="mt-3 w-full rounded-lg border-slate-300 text-sm focus:border-[var(--brand)] focus:ring-[var(--brand)]">
                                @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                <div class="mt-3 flex gap-2">
                                    @foreach ($labelHex as $c => $hex)
                                        <label class="cursor-pointer"><input type="radio" name="color" value="{{ $c }}" class="peer sr-only" @checked($loop->first)>
                                            <span class="block size-6 rounded-full ring-offset-2 peer-checked:ring-2 peer-checked:ring-slate-800" style="background: {{ $hex }}"></span></label>
                                    @endforeach
                                </div>
                                <div class="mt-5 flex justify-end gap-2">
                                    <button type="button" @click="add = false" class="rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100">Cancel</button>
                                    <button class="rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background: var(--brand)">Create</button>
                                </div>
                            </form>
                        </div>
                    </template>
                </div>
                @forelse ($labels as $l)
                    @php $active = isset($label) && $label && $label->id === $l->id; @endphp
                    <a href="{{ route('webmail.label', $l) }}" @class(['flex items-center gap-3 rounded-r-full rounded-l-lg px-3 py-2 text-sm', 'bg-slate-200/80 font-semibold text-slate-900' => $active, 'text-slate-600 hover:bg-slate-200/60' => ! $active])>
                        <span class="size-3 shrink-0 rounded-sm" style="background: {{ $labelHex[$l->color] ?? '#64748b' }}"></span>
                        <span class="flex-1 truncate">{{ $l->name }}</span>
                    </a>
                @empty
                    <p class="px-3 py-1 text-xs text-slate-400">No labels yet.</p>
                @endforelse
            </nav>
            <div class="mt-3 border-t border-slate-200 px-3 pt-3 text-xs text-slate-500">
                <div class="mb-1 flex justify-between"><span>Storage</span><span>{{ number_format(($usedBytes ?? 0) / 1048576, 1) }} of {{ number_format($box->quota_mb) }} MB</span></div>
                <div class="h-1.5 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full {{ $pct >= 90 ? 'bg-rose-500' : 'bg-slate-500' }}" style="width: {{ $pct }}%"></div></div>
            </div>
        </aside>

        {{-- Main --}}
        <main class="min-w-0 flex-1 overflow-y-auto p-2 sm:p-3 lg:pl-0">
            <div class="min-h-full rounded-2xl bg-white shadow-sm">
                @if (session('success') || session('warning') || $errors->any())
                    <div class="px-4 pt-4"><x-flash /></div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>
</div>
<script>
    // Unread-count polling (every 60 s) so new mail shows up without reloading.
    setInterval(() => {
        fetch(@json(route('webmail.poll')), { headers: { 'Accept': 'application/json' } })
            .then(r => r.ok ? r.json() : null)
            .then(d => { if (!d) return; for (const [k, v] of Object.entries(d.counts)) { document.querySelectorAll('[data-count="' + k + '"]').forEach(el => el.textContent = v > 0 ? v : ''); } })
            .catch(() => {});
    }, 60000);
</script>
@stack('scripts')
</body>
</html>
