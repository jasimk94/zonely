<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('partials.head')</head>
<body class="h-full" x-data="{ sidebar: false }">
@php
    $u = auth()->user();
    $nav = [
        'Overview' => [['admin', 'Service health', 'admin.access']],
        'People' => [['admin.customers', 'Customers & staff', 'customers.view'], ['admin.subdomains', 'Customer domains', 'customers.view'], ['admin.mailboxes', 'Email accounts', 'customers.view']],
        'Domains & DNS' => [['admin.domains', 'Domain inventory', 'domains.manage'], ['admin.cloudflare', 'Cloudflare connections', 'cloudflare.manage'], ['admin.dns', 'DNS records & history', 'audit.view']],
        'Mail' => [['admin.mail-server', 'Mail server', 'mail.manage'], ['admin.temp-mail', 'Temporary mail policy', 'mail.manage']],
        'Billing' => [['admin.plans', 'Plans & limits', 'plans.manage'], ['admin.coupons', 'Coupons', 'plans.manage'], ['admin.subscriptions', 'Subscriptions', 'billing.manage'], ['admin.orders', 'Orders', 'billing.manage'], ['admin.payments', 'Payments & reconciliation', 'billing.manage'], ['admin.payment-events', 'bKash events', 'billing.manage'], ['admin.invoices', 'Invoices', 'billing.manage']],
        'Trust & support' => [['admin.abuse', 'Abuse reports', 'abuse.manage'], ['admin.support', 'Support tickets', 'support.manage'], ['admin.live-chat', 'Live chat', 'support.manage'], ['admin.live-chat.settings', 'WhatsApp & Live Chat', 'support.manage']],
        'System' => [['admin.settings', 'Settings & tax', 'settings.manage'], ['admin.branding', 'Branding', 'settings.manage'], ['admin.templates', 'Notification templates', 'settings.manage'], ['admin.smtp', 'SMTP server', 'settings.manage'], ['admin.bkash', 'bKash payment API', 'settings.manage'], ['admin.api', 'API settings', 'settings.manage'], ['admin.staff', 'Roles & staff', 'settings.manage'], ['admin.audit', 'Audit trail', 'audit.view'], ['admin.logs', 'System log', 'audit.view']],
    ];
@endphp
<div x-show="sidebar" x-cloak @click="sidebar=false" class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden"></div>
<aside :class="sidebar ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-slate-900 text-slate-300 transition-transform lg:translate-x-0">
    <div class="flex h-16 shrink-0 items-center gap-2 border-b border-white/10 px-5">
        <span class="flex size-8 items-center justify-center rounded-lg bg-brand text-white"><svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/></svg></span>
        <span class="font-semibold text-white">{{ config('app.name') }}</span><span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide">Admin</span>
    </div>
    <nav class="flex-1 overflow-y-auto px-3 pb-6">
        @foreach ($nav as $section => $items)
            @php $items = array_filter($items, fn ($i) => $u->hasPermission($i[2])); @endphp
            @if ($items)
                <p class="mt-5 mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $section }}</p>
                @foreach ($items as [$route, $label])
                    @php $base = preg_replace('/\.index$/', '', $route); $active = request()->routeIs($route) || ($route !== 'admin' && request()->routeIs($base.'.*')); @endphp
                    <a href="{{ route($route) }}" class="block rounded-lg px-3 py-2 text-sm no-underline {{ $active ? 'bg-white/10 font-medium text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">{{ $label }}</a>
                @endforeach
            @endif
        @endforeach
        <p class="mt-5 mb-1 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Switch</p>
        <a href="{{ route('dashboard') }}" class="block rounded-lg px-3 py-2 text-sm text-slate-300 no-underline hover:bg-white/5 hover:text-white">Customer dashboard</a>
    </nav>
</aside>
<div class="lg:pl-72">
    <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
        <button @click="sidebar = true" class="btn-ghost -ml-2 lg:hidden" aria-label="Open navigation"><svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
        <div class="flex-1 text-sm text-slate-500">Signed in as <span class="font-medium text-slate-800">{{ $u->email }}</span> <x-badge status="active">{{ str_replace('_', ' ', $u->role) }}</x-badge></div>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-ghost btn-sm">Log out</button></form>
    </header>
    <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <x-flash />
        @if (auth()->user()?->isSuperAdmin() && ! app()->runningUnitTests() && ! \App\Support\Background::schedulerAlive())
            <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" x-data="{ open: false }">
                <p><strong>The cron job is not running.</strong> Domains, DNS records and mail setup still work (they run directly after each action), but renewals, reminders and the 15-minute Cloudflare sync need cron.
                    <button type="button" class="font-medium underline" @click="open = !open">How to fix</button></p>
                <div x-show="open" x-cloak class="mt-2 space-y-1 text-xs">
                    <p>Add this cron job (hPanel → Advanced → Cron Jobs, cPanel → Cron Jobs, or <span class="font-mono">crontab -e</span>), every minute:</p>
                    <p class="break-all rounded bg-white px-2 py-1 font-mono">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</p>
                </div>
            </div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
