@extends('layouts.app')
@section('title', 'Domain')
@section('content')
<x-page-header title="Find your domain" eyebrow="Domain" subtitle="Search a name and register it on any of the domains we offer." />

<div class="card mb-6">
    <form method="GET" class="card-body">
        <label for="q" class="sr-only">Domain name</label>
        <div class="flex flex-col gap-3 sm:flex-row">
            <div class="relative flex-1">
                <svg class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" d="M21 21l-4.3-4.3M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
                <input id="q" name="q" value="{{ $q }}" class="input h-12 pl-10 text-base" placeholder="e.g. mybrand" autofocus autocomplete="off" maxlength="63">
            </div>
            <button class="btn-primary h-12 px-6">Search</button>
        </div>
        <p class="hint mt-2">Letters, numbers and hyphens. 1 to 63 characters.</p>
    </form>
</div>

@if ($q !== '')
    <div class="card">
        <div class="card-header"><h2 class="card-title">Results for “{{ $q }}”</h2></div>
        @if (empty($results))
            <x-empty title="No domains available" text="There are no domains available for your plan right now." />
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($results as $r)
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-mono text-base font-medium text-slate-900">{{ $r['fqdn'] }}</p>
                            <p class="text-xs {{ $r['available'] ? 'text-emerald-600' : 'text-slate-500' }}">{{ $r['available'] ? 'Available' : $r['reason'] }}</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <span class="text-sm font-medium text-slate-700">{{ (float) $r['price'] > 0 ? 'BDT '.$r['price'].' / year' : 'Free' }}</span>
                            @if ($r['available'])
                                <a href="{{ route('dashboard.domains.create', ['domain' => $r['domain']->public_id, 'label' => $r['label']]) }}" class="btn-primary btn-sm">Register</a>
                            @else
                                <span class="btn-secondary btn-sm pointer-events-none opacity-50">Unavailable</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@else
    <div class="card">
        <div class="card-header"><h2 class="card-title">Domains you can register on</h2></div>
        @if ($domains->isEmpty())
            <x-empty title="No domains available" text="Your plan does not include domains, or you have reached your limit."><a href="{{ route('dashboard.billing.plans') }}" class="btn-secondary btn-sm">See plans</a></x-empty>
        @else
            <ul class="grid gap-px bg-slate-100 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($domains as $d)
                    <li class="bg-white p-5">
                        <p class="font-mono font-medium text-slate-900">.{{ $d->name }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ $d->parentDomain?->tagline ?: 'Ready to use' }}</p>
                        <p class="mt-3 text-sm font-medium">{{ (float) $d->capabilities?->domain_price_yearly > 0 ? 'BDT '.$d->capabilities->domain_price_yearly.' / year' : 'Free with your plan' }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
@endsection
