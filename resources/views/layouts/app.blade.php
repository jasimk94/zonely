<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('partials.head')</head>
<body class="h-full" x-data="{ sidebar: false }">
@php
    $unread = auth()->user()->unreadNotifications()->count();
    $nav = [
        'Overview' => [
            ['dashboard', 'Dashboard', 'M3 12l9-9 9 9M5 10v10h14V10'],
            ['dashboard.account.notifications', 'Notifications'.($unread ? " ($unread)" : ''), 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0'],
        ],
        'Domain' => [
            ['dashboard.domains.search', 'Domain', 'M21 21l-4.3-4.3M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z'],
            ['dashboard.domains.create', 'Create Domain', 'M12 4v16m8-8H4'],
            ['dashboard.domains', 'My Domain', 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 010 18M12 3a15 15 0 000 18'],
        ],
        'Mail' => [
            ['dashboard.mail.create', 'Create Mail', 'M12 4v16m8-8H4'],
            ['dashboard.mail', 'My Mail', 'M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
            ['webmail.login', 'Login to Mail', 'M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1'],
            ['dashboard.mail.temp', 'Temporary inbox', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
        ],
        'Billing' => [
            ['dashboard.wallet', 'Wallet · BDT '.number_format((float) auth()->user()->balance, 2), 'M21 12V7H5a2 2 0 010-4h14v4M3 5v14a2 2 0 002 2h16v-5M18 12a2 2 0 000 4h4v-4h-4z'],
            ['dashboard.billing', 'Subscription', 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
            ['dashboard.billing.plans', 'Plans & pricing', 'M7 7h.01M7 3h5c.5 0 1 .2 1.4.6l7 7a2 2 0 010 2.8l-7 7a2 2 0 01-2.8 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z'],
            ['dashboard.billing.payments', 'Payment history', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2'],
            ['dashboard.billing.invoices', 'Invoices', 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.6a1 1 0 01.7.3l5.4 5.4a1 1 0 01.3.7V19a2 2 0 01-2 2z'],
        ],
        'Account' => [
            ['dashboard.account', 'Profile', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            ['dashboard.account.security', 'Password & 2FA', 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z'],
            ['dashboard.account.sessions', 'Sessions & devices', 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
            ['dashboard.account.tokens', 'API tokens', 'M15 7a2 2 0 012 2m4 0a6 6 0 01-7.7 5.7L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.6a1 1 0 01.3-.7l6-6A6 6 0 1121 9z'],
            ['dashboard.support', 'Support tickets', 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'],
        ],
    ];
@endphp
<div x-show="sidebar" x-cloak @click="sidebar=false" class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden"></div>
<aside :class="sidebar ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-200 bg-white transition-transform lg:translate-x-0">
    <div class="flex h-16 shrink-0 items-center border-b border-slate-100 px-5"><x-logo :href="route('dashboard')" /></div>
    <nav class="flex-1 overflow-y-auto px-3 pb-6">
        @foreach ($nav as $section => $items)
            <p class="nav-section">{{ $section }}</p>
            @foreach ($items as [$route, $label, $icon])
                @php
                    $active = request()->routeIs($route) || ($route !== 'dashboard' && ! str_ends_with($route, '.create') && request()->routeIs($route.'.*') && ! collect($items)->contains(fn ($i) => $i[0] !== $route && str_starts_with($i[0], $route.'.') && request()->routeIs($i[0].'*')));
                @endphp
                <a href="{{ route($route) }}" class="nav-link {{ $active ? 'active' : '' }}" @if ($route === 'webmail.login') target="_blank" rel="noopener" @endif>
                    <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>{{ $label }}
                </a>
            @endforeach
        @endforeach
        @if (auth()->user()->isStaff())
            <p class="nav-section">Staff</p>
            <a href="{{ route('admin') }}" class="nav-link"><svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M10.3 4.3c.4-1.8 3-1.8 3.4 0a1.7 1.7 0 002.6 1.1c1.5-1 3.3.8 2.4 2.4a1.7 1.7 0 001 2.5c1.9.5 1.9 3.1 0 3.6a1.7 1.7 0 00-1 2.5c.9 1.6-.9 3.4-2.4 2.4a1.7 1.7 0 00-2.6 1.1c-.4 1.8-3 1.8-3.4 0a1.7 1.7 0 00-2.6-1.1c-1.5 1-3.3-.8-2.4-2.4a1.7 1.7 0 00-1-2.5c-1.9-.5-1.9-3.1 0-3.6a1.7 1.7 0 001-2.5c-.9-1.6.9-3.4 2.4-2.4a1.7 1.7 0 002.6-1.1zM15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Admin panel</a>
        @endif
    </nav>
</aside>

<div class="lg:pl-72">
    <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
        <button @click="sidebar = true" class="btn-ghost -ml-2 lg:hidden" aria-label="Open navigation"><svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
        <div class="flex-1"></div>
        <div x-data="{ open: false }" class="relative">
            <button @click="open = !open" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-100">
                <span class="flex size-8 items-center justify-center rounded-full bg-brand/10 font-semibold text-brand">{{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="hidden text-left sm:block"><span class="block font-medium text-slate-900">{{ auth()->user()->name }}</span><span class="block text-xs text-slate-500">{{ auth()->user()->email }}</span></span>
            </button>
            <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-2 w-52 rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                <a href="{{ route('dashboard.account') }}" class="block px-4 py-2 text-sm text-slate-700 no-underline hover:bg-slate-50">Profile</a>
                <a href="{{ route('dashboard.wallet') }}" class="block px-4 py-2 text-sm text-slate-700 no-underline hover:bg-slate-50">Wallet (BDT {{ number_format((float) auth()->user()->balance, 2) }})</a>
                <a href="{{ route('dashboard.billing') }}" class="block px-4 py-2 text-sm text-slate-700 no-underline hover:bg-slate-50">Billing</a>
                <a href="{{ route('home') }}" class="block px-4 py-2 text-sm text-slate-700 no-underline hover:bg-slate-50">Public website</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50">Log out</button></form>
            </div>
        </div>
    </header>
    <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <x-flash />
        @yield('content')
    </main>
</div>
@include('partials.support-widget', ['area' => 'dashboard'])
</body>
</html>
