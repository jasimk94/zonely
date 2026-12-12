@extends('layouts.app')
@section('title', 'My subdomains')
@section('content')
<x-page-header title="My subdomains" eyebrow="Subdomain" subtitle="Subdomains on platform domains where subdomain service is enabled.">
    <x-slot:actions><a href="{{ route('dashboard.subdomains.create') }}" class="btn-primary">Create subdomain</a></x-slot:actions>
</x-page-header>

@unless ($enabled)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Your current plan does not include subdomains. <a href="{{ route('dashboard.billing.plans') }}">See plans</a>.</div>
@endunless

<div class="card mb-6 card-body"><x-usage label="Subdomains used" :used="$used" :limit="$limit" /></div>

<div class="card">
    <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
        <input name="q" value="{{ request('q') }}" class="input sm:flex-1" placeholder="Search subdomains…" aria-label="Search">
        <select name="status" class="input sm:w-44" aria-label="Status">
            <option value="">All statuses</option>
            @foreach (['pending', 'active', 'failed', 'suspended', 'read_only', 'deleting'] as $st)<option value="{{ $st }}" @selected(request('status') === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>@endforeach
        </select>
        <select name="sort" class="input sm:w-40" aria-label="Sort"><option value="created_at">Newest</option><option value="fqdn" @selected(request('sort') === 'fqdn')>Name</option><option value="status" @selected(request('sort') === 'status')>Status</option></select>
        <button class="btn-secondary">Filter</button>
    </form>
    @if ($subdomains->isEmpty())
        <x-empty title="No subdomains found" text="Pick a parent domain and choose a name to get started."><a href="{{ route('dashboard.subdomains.create') }}" class="btn-primary btn-sm">Create subdomain</a></x-empty>
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Subdomain</th><th>Points to</th><th>Status</th><th>DNS check</th><th>Created</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($subdomains as $s)
                <tr>
                    <td data-label="Subdomain"><a href="{{ route('dashboard.subdomains.show', $s) }}" class="font-mono font-medium">{{ $s->fqdn }}</a></td>
                    <td data-label="Points to"><span class="text-xs text-slate-500">{{ $s->record_type }}</span> <span class="font-mono text-xs">{{ \Illuminate\Support\Str::limit($s->target, 40) }}</span></td>
                    <td data-label="Status"><x-badge :status="$s->status" /></td>
                    <td data-label="DNS check" class="text-xs text-slate-500">{{ $s->last_verified_at ? $s->last_verification_result.' · '.$s->last_verified_at->diffForHumans() : '—' }}</td>
                    <td data-label="Created" class="text-xs text-slate-500">{{ $s->created_at->toFormattedDateString() }}</td>
                    <td class="text-right"><a href="{{ route('dashboard.subdomains.show', $s) }}" class="btn-ghost btn-sm">Manage</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $subdomains->links() }}</div>
    @endif
</div>
@endsection
