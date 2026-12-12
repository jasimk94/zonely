@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<x-page-header title="Welcome back, {{ strtok(auth()->user()->name, ' ') }}" :subtitle="'Plan: '.($plan?->name ?? 'None').($subscription?->current_period_end ? ' · renews '.$subscription->current_period_end->toFormattedDateString() : '')">
    <x-slot:actions>
        <a href="{{ route('dashboard.subdomains.create') }}" class="btn-primary">New subdomain</a>
        <a href="{{ route('dashboard.mail.temp.create') }}" class="btn-secondary">New temp inbox</a>
    </x-slot:actions>
</x-page-header>

@if (! auth()->user()->hasVerifiedEmail())
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Please verify your email address. <form method="POST" action="{{ route('verification.send') }}" class="inline">@csrf<button class="font-medium underline">Resend link</button></form></div>
@endif
@if ($latestSubscription && in_array($latestSubscription->status, ['past_due', 'grace_period', 'suspended', 'expired'], true))
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        Your {{ $latestSubscription->plan->name }} subscription is <strong>{{ str_replace('_', ' ', $latestSubscription->status) }}</strong>.
        @if ($latestSubscription->grace_ends_at && $latestSubscription->status === 'grace_period') New resources are blocked after {{ $latestSubscription->grace_ends_at->toFormattedDateString() }}. @endif
        <a href="{{ route('dashboard.billing.plans') }}" class="font-medium">Renew now</a>
    </div>
@endif

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-stat label="Subdomains" :value="($usage['subdomain.max']['used'] ?? 0).' / '.($usage['subdomain.max']['value'] ?? '∞')" :href="route('dashboard.subdomains')" />
    <x-stat label="Active temp inboxes" :value="$tempInboxes.' / '.($usage['temp_mail.max']['value'] ?? '∞')" :href="route('dashboard.mail.temp')" />
    <x-stat label="Mailboxes" :value="($usage['mailbox.max']['used'] ?? 0).' / '.($usage['mailbox.max']['value'] ?? '∞')" :href="route('dashboard.mail.mailboxes')" />
    <x-stat label="Subscription" :value="$subscription ? ucfirst(str_replace('_', ' ', $subscription->status)) : 'None'" :hint="$subscription?->interval ? ucfirst($subscription->interval).' billing' : null" :href="route('dashboard.billing')" />
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Recent subdomains</h2><a href="{{ route('dashboard.subdomains') }}" class="text-sm">All</a></div>
        @forelse ($subdomains as $s)
            <a href="{{ route('dashboard.subdomains.show', $s) }}" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm no-underline last:border-0 hover:bg-slate-50"><span class="truncate font-mono text-slate-800">{{ $s->fqdn }}</span><x-badge :status="$s->status" /></a>
        @empty
            <x-empty title="No subdomains yet"><a href="{{ route('dashboard.subdomains.create') }}" class="btn-primary btn-sm">Create one</a></x-empty>
        @endforelse
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Recent mailboxes</h2><a href="{{ route('dashboard.mail.mailboxes') }}" class="text-sm">All</a></div>
        @forelse ($mailboxes as $m)
            <a href="{{ route('dashboard.mail.mailboxes.show', $m) }}" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm no-underline last:border-0 hover:bg-slate-50"><span class="truncate font-mono text-slate-800">{{ $m->address }}</span><x-badge :status="$m->status" /></a>
        @empty
            <x-empty title="No mailboxes yet" text="Mailboxes depend on your plan and on domains with mailbox service enabled." />
        @endforelse
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Plan usage</h2><a href="{{ route('dashboard.billing.plans') }}" class="text-sm">Upgrade</a></div>
        <div class="card-body space-y-4">
            @foreach ($usage as $key => $row)
                @if (array_key_exists('used', $row))<x-usage :label="$row['label']" :used="$row['used']" :limit="$row['value']" />@endif
            @endforeach
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Recent activity</h2></div>
        <ul class="divide-y divide-slate-100">
            @forelse ($activity as $a)
                <li class="flex justify-between gap-3 px-5 py-3 text-sm"><span class="text-slate-700">{{ \Illuminate\Support\Str::of($a->action)->replace(['.', '_'], ' ')->ucfirst() }}</span><span class="shrink-0 text-xs text-slate-500">{{ $a->created_at->diffForHumans() }}</span></li>
            @empty
                <li class="px-5 py-6 text-sm text-slate-500">No activity yet.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
