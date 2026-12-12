@extends('layouts.public')
@section('content')
<section class="relative overflow-hidden">
    <div class="absolute inset-0 -z-10 bg-[radial-gradient(60rem_30rem_at_70%_-10%,color-mix(in_oklab,var(--brand)_14%,transparent),transparent)]"></div>
    <div class="mx-auto max-w-7xl px-4 pt-16 pb-20 sm:px-6 lg:pt-24">
        <div class="mx-auto max-w-3xl text-center">
            <p class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-600">Cloudflare-powered DNS automation</p>
            <h1 class="mt-6 text-4xl font-semibold tracking-tight text-slate-900 sm:text-6xl">Subdomains and email, <span class="text-brand">done properly.</span></h1>
            <p class="mt-6 text-lg leading-8 text-slate-600">Claim a subdomain in seconds, spin up a disposable inbox, or host real mailboxes on your own domain. Two clear products, one trustworthy dashboard.</p>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="{{ route('register') }}" class="btn-primary px-6">Create free account</a>
                <a href="{{ route('temp-mail') }}" class="btn-secondary px-6">Try temporary mail</a>
            </div>
        </div>

        <div class="mx-auto mt-16 grid max-w-5xl gap-6 md:grid-cols-2">
            <a href="{{ route('public.subdomains') }}" class="card group p-6 no-underline transition hover:shadow-md">
                <div class="flex size-11 items-center justify-center rounded-lg bg-brand/10 text-brand"><svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" d="M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 010 18"/></svg></div>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">Subdomain Management</h2>
                <p class="mt-2 text-sm text-slate-600">Pick a parent domain, choose your label, and we publish the DNS record through Cloudflare. Status, propagation checks and history included.</p>
                <p class="mt-4 font-mono text-sm text-slate-500">shop.<span class="text-slate-900">example.com</span></p>
            </a>
            <a href="{{ route('public.mail') }}" class="card group p-6 no-underline transition hover:shadow-md">
                <div class="flex size-11 items-center justify-center rounded-lg bg-sky-100 text-sky-600"><svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" d="M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg></div>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">Mail Management</h2>
                <p class="mt-2 text-sm text-slate-600">Disposable receive-only inboxes for testing and sign-ups, or persistent mailboxes with IMAP/SMTP on a real mail host — with MX, SPF, DKIM and DMARC handled.</p>
                <p class="mt-4 font-mono text-sm text-slate-500">hello@<span class="text-slate-900">mail-example.com</span></p>
            </a>
        </div>
    </div>
</section>

<section class="border-y border-slate-200 bg-slate-50 py-16">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 sm:px-6 md:grid-cols-3">
        @foreach ([['Separate by design', 'Subdomain and Mail are independent products with their own quotas, status and workflows. You always know what you are creating.'], ['Verified before activation', 'Payments are confirmed server-to-server with bKash before anything is activated. No surprises, no double charges.'], ['Nothing silently deleted', 'If a service or payment lapses, your resources are kept and you are notified. Clear grace periods, clear rules.']] as [$t, $d])
            <div><h3 class="font-semibold text-slate-900">{{ $t }}</h3><p class="mt-2 text-sm text-slate-600">{{ $d }}</p></div>
        @endforeach
    </div>
</section>

@if ($plans->isNotEmpty())
<section class="py-20">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="mb-10 text-center"><h2 class="text-3xl font-semibold tracking-tight text-slate-900">Simple pricing</h2><p class="mt-2 text-slate-600">Pay monthly or yearly with bKash. Start free.</p></div>
        @include('partials.plan-cards')
    </div>
</section>
@endif
@endsection
