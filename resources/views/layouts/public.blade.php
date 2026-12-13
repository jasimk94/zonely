<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('partials.head')</head>
<body class="flex min-h-full flex-col bg-white">
<header x-data="{ open: false }" class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
        <x-logo />
        <nav class="hidden items-center gap-1 lg:flex">
            @foreach ([['public.subdomains', 'Subdomains'], ['public.mail', 'Email'], ['temp-mail', 'Temp mail'], ['public.pricing', 'Pricing'], ['public.docs', 'How it works'], ['public.faq', 'FAQ']] as [$r, $l])
                <a href="{{ route($r) }}" class="rounded-lg px-3 py-2 text-sm font-medium no-underline {{ request()->routeIs($r) ? 'text-slate-900' : 'text-slate-600 hover:text-slate-900' }}">{{ $l }}</a>
            @endforeach
        </nav>
        <div class="hidden items-center gap-2 lg:flex">
            @auth
                <a href="{{ route('dashboard') }}" class="btn-primary">Dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn-ghost">Log in</a>
                <a href="{{ route('register') }}" class="btn-primary">Get started</a>
            @endauth
        </div>
        <button @click="open = !open" class="btn-ghost lg:hidden" aria-label="Menu"><svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    </div>
    <div x-show="open" x-cloak class="border-t border-slate-200 px-4 py-3 lg:hidden">
        @foreach ([['public.subdomains', 'Subdomains'], ['public.mail', 'Email'], ['temp-mail', 'Temp mail'], ['public.custom-email', 'Custom-domain email'], ['public.pricing', 'Pricing'], ['public.docs', 'How it works'], ['public.faq', 'FAQ'], ['public.contact', 'Contact']] as [$r, $l])
            <a href="{{ route($r) }}" class="block rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 no-underline hover:bg-slate-50">{{ $l }}</a>
        @endforeach
        <div class="mt-3 grid grid-cols-2 gap-2">
            @auth <a href="{{ route('dashboard') }}" class="btn-primary col-span-2">Dashboard</a>
            @else <a href="{{ route('login') }}" class="btn-secondary">Log in</a><a href="{{ route('register') }}" class="btn-primary">Get started</a> @endauth
        </div>
    </div>
</header>

<main class="flex-1">
    @if (session('success') || session('warning') || $errors->any())
        <div class="mx-auto max-w-7xl px-4 pt-6 sm:px-6"><x-flash /></div>
    @endif
    @yield('content')
</main>

<footer class="border-t border-slate-200 bg-slate-50">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-4">
        <div>
            <x-logo />
            <p class="mt-3 text-sm text-slate-500">Subdomains and email on domains you can trust. DNS automation powered by Cloudflare.</p>
        </div>
        <div>
            <p class="text-sm font-semibold text-slate-900">Products</p>
            <ul class="mt-3 space-y-2 text-sm">
                <li><a href="{{ route('public.subdomains') }}" class="text-slate-600 no-underline hover:text-slate-900">Subdomains</a></li>
                <li><a href="{{ route('temp-mail') }}" class="text-slate-600 no-underline hover:text-slate-900">Temporary mail</a></li>
                <li><a href="{{ route('public.custom-email') }}" class="text-slate-600 no-underline hover:text-slate-900">Custom-domain email</a></li>
                <li><a href="{{ route('public.pricing') }}" class="text-slate-600 no-underline hover:text-slate-900">Pricing</a></li>
            </ul>
        </div>
        <div>
            <p class="text-sm font-semibold text-slate-900">Resources</p>
            <ul class="mt-3 space-y-2 text-sm">
                <li><a href="{{ route('public.docs') }}" class="text-slate-600 no-underline hover:text-slate-900">How it works</a></li>
                <li><a href="{{ route('public.faq') }}" class="text-slate-600 no-underline hover:text-slate-900">FAQ</a></li>
                <li><a href="{{ url('/docs/api') }}" class="text-slate-600 no-underline hover:text-slate-900">API reference</a></li>
                <li><a href="{{ route('public.contact') }}" class="text-slate-600 no-underline hover:text-slate-900">Contact & support</a></li>
            </ul>
        </div>
        <div>
            <p class="text-sm font-semibold text-slate-900">Legal</p>
            <ul class="mt-3 space-y-2 text-sm">
                <li><a href="{{ route('public.legal', 'terms') }}" class="text-slate-600 no-underline hover:text-slate-900">Terms of Service</a></li>
                <li><a href="{{ route('public.legal', 'privacy') }}" class="text-slate-600 no-underline hover:text-slate-900">Privacy Policy</a></li>
                <li><a href="{{ route('public.legal', 'acceptable-use') }}" class="text-slate-600 no-underline hover:text-slate-900">Acceptable Use Policy</a></li>
                <li><a href="{{ route('public.abuse') }}" class="text-slate-600 no-underline hover:text-slate-900">Report abuse</a></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-slate-200 py-5 text-center text-xs text-slate-500">© {{ date('Y') }} {{ $brand['name'] }}. All rights reserved.</div>
</footer>
@include('partials.support-widget', ['area' => 'public'])
</body>
</html>
