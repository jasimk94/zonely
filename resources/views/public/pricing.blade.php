@extends('layouts.public')
@section('title', 'Pricing')
@section('content')
@php $price = fn ($v) => (float) $v > 0 ? 'BDT '.number_format((float) $v, 0).' / year' : 'Free'; @endphp
<div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
    <div class="mb-10 text-center">
        <h1 class="text-4xl font-semibold tracking-tight text-slate-900">Pricing</h1>
        <p class="mt-3 text-slate-600">Domains and email are two separate products. Buy only what you need, pay yearly from your wallet or with bKash.</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card flex flex-col" id="domain-pricing">
            <div class="card-header"><div><p class="text-xs font-semibold uppercase tracking-wide text-brand">Product 1</p><h2 class="text-xl font-semibold text-slate-900">Domain</h2></div></div>
            <div class="card-body flex-1 space-y-4">
                <p class="text-sm text-slate-600">Register <span class="font-mono">yourname.extension</span>. DNS management, custom nameservers and auto-renew are included.</p>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Extension</th><th class="text-right">Price</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($domainPrices as $d)
                        <tr><td class="font-mono">.{{ $d->name }}</td><td class="text-right font-medium">{{ $price($d->capabilities?->domain_price_yearly) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="text-slate-500">No domains on sale right now.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            <div class="border-t border-slate-100 p-5"><a href="{{ auth()->check() ? route('dashboard.domains.search') : route('register') }}" class="btn-primary w-full">Buy a domain</a></div>
        </section>

        <section class="card flex flex-col" id="email-pricing">
            <div class="card-header"><div><p class="text-xs font-semibold uppercase tracking-wide text-brand">Product 2</p><h2 class="text-xl font-semibold text-slate-900">Email</h2></div></div>
            <div class="card-body flex-1 space-y-4">
                <p class="text-sm text-slate-600">Professional email such as <span class="font-mono">you@extension</span> with webmail, {{ round(\App\Services\Mail\BuiltInMail::storageMb() / 1024, 1) }} GB storage and spam filtering. Priced per email account.</p>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Email on</th><th class="text-right">Price per account</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($emailPrices as $d)
                        <tr><td class="font-mono">{{ '@'.$d->name }}</td><td class="text-right font-medium">{{ $price($d->capabilities?->mailbox_price_yearly) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="text-slate-500">No email domains on sale right now.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            <div class="border-t border-slate-100 p-5"><a href="{{ auth()->check() ? route('dashboard.mail.create') : route('register') }}" class="btn-primary w-full">Buy email</a></div>
        </section>
    </div>

    @if ($plans->isNotEmpty())
        <div class="mt-16 mb-8 text-center">
            <h2 class="text-2xl font-semibold tracking-tight text-slate-900">Optional plans</h2>
            <p class="mt-2 text-sm text-slate-600">Not needed to buy a domain or email. Plans add temporary inboxes, API access and faster support.</p>
        </div>
        @include('partials.plan-cards')
    @endif
</div>
@endsection
