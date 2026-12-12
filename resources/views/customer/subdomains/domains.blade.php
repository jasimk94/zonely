@extends('layouts.app')
@section('title', 'Parent domains')
@section('content')
<x-page-header title="Available parent domains" eyebrow="Subdomain" subtitle="Only domains with subdomain service enabled for your plan are shown." />
@if ($domains->isEmpty())
    <div class="card"><x-empty title="No parent domains available" text="Subdomain service is not available on any domain for your plan right now, or you've reached your limit."><a href="{{ route('dashboard.billing.plans') }}" class="btn-secondary btn-sm">View plans</a></x-empty></div>
@else
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($domains as $d)
            <div class="card card-body flex flex-col">
                <div class="flex items-center justify-between gap-2"><p class="truncate font-mono text-lg font-semibold text-slate-900">.{{ $d->displayName() }}</p>@if ($d->parentDomain?->featured)<span class="rounded bg-brand/10 px-2 py-0.5 text-xs font-medium text-brand">Featured</span>@endif</div>
                @if ($d->parentDomain?->tagline)<p class="mt-1 text-sm text-slate-500">{{ $d->parentDomain->tagline }}</p>@endif
                <p class="mt-3 text-xs text-slate-500">Record: {{ $d->subdomain_record_type }} · {{ $d->allow_custom_target ? 'custom targets allowed' : 'platform target' }}</p>
                <div class="mt-auto pt-4"><a href="{{ route('dashboard.subdomains.create', ['domain' => $d->public_id]) }}" class="btn-primary btn-sm w-full">Create on this domain</a></div>
            </div>
        @endforeach
    </div>
@endif
@endsection
