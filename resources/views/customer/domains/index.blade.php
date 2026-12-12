@extends('layouts.app')
@section('title', 'My Domain')
@section('content')
<x-page-header title="My Domain" eyebrow="Domain" subtitle="All domains registered on your account.">
    <x-slot:actions><a href="{{ route('dashboard.domains.search') }}" class="btn-secondary">Search</a><a href="{{ route('dashboard.domains.create') }}" class="btn-primary">Create Domain</a></x-slot:actions>
</x-page-header>

@unless ($enabled)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Your current plan does not include domains. <a href="{{ route('dashboard.billing.plans') }}">See plans</a>.</div>
@endunless

<div class="card mb-6 card-body"><x-usage label="Domains used" :used="$used" :limit="$limit" /></div>

<div class="card">
    <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
        <input name="q" value="{{ request('q') }}" class="input sm:flex-1" placeholder="Search your domains…" aria-label="Search">
        <select name="status" class="input sm:w-44" aria-label="Status">
            <option value="">All statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            <option value="expired" @selected(request('status') === 'expired')>Expired</option>
        </select>
        <select name="sort" class="input sm:w-44" aria-label="Sort"><option value="created_at">Newest</option><option value="fqdn" @selected(request('sort') === 'fqdn')>Name</option><option value="expires_at" @selected(request('sort') === 'expires_at')>Expiry date</option></select>
        <button class="btn-secondary">Filter</button>
    </form>
    @if ($items->isEmpty())
        <x-empty title="No domains yet" text="Search for a name and register it in a few seconds."><a href="{{ route('dashboard.domains.search') }}" class="btn-primary btn-sm">Find a domain</a></x-empty>
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Domain Name</th><th>Status</th><th>Purchase Date</th><th>Expiration Date</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($items as $s)
                @php $soon = $s->expires_at && $s->expires_at->isFuture() && $s->expires_at->lt(now()->addDays(30)); @endphp
                <tr>
                    <td data-label="Domain Name"><a href="{{ route('dashboard.domains.show', $s) }}" class="font-mono font-medium">{{ $s->fqdn }}</a></td>
                    <td data-label="Status">
                        @if ($s->status === 'active')<x-badge status="active">Active</x-badge>
                        @elseif ($s->status === 'expired')<x-badge status="expired">Expired</x-badge>
                        @elseif ($s->status === 'pending')<x-badge status="pending">Setting up</x-badge>
                        @else<x-badge status="off">Inactive</x-badge> <span class="text-xs text-slate-500">{{ ucfirst(str_replace('_', ' ', $s->status)) }}</span>@endif
                    </td>
                    <td data-label="Purchase Date" class="text-sm text-slate-600">{{ ($s->purchased_at ?? $s->created_at)->toFormattedDateString() }}</td>
                    <td data-label="Expiration Date" class="text-sm {{ $soon ? 'font-medium text-amber-700' : 'text-slate-600' }}">{{ $s->expires_at?->toFormattedDateString() ?? '—' }}@if ($soon) <span class="text-xs">(soon)</span>@endif</td>
                    <td class="text-right"><a href="{{ route('dashboard.domains.show', $s) }}" class="btn-secondary btn-sm">Manage Domain</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $items->links() }}</div>
    @endif
</div>
@endsection
