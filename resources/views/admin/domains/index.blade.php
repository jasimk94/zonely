@extends('layouts.admin')
@section('title', 'Domains')
@section('content')
<x-page-header title="Domain inventory" eyebrow="Domains & DNS" subtitle="Domain and Mail are separate services. Each domain has its own independent switches.">
    <x-slot:actions><a href="{{ route('admin.domains.create') }}" class="btn-primary">Add domain</a></x-slot:actions>
</x-page-header>
<form method="GET" class="card mb-4 flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap">
    <input name="q" value="{{ request('q') }}" class="input sm:w-56" placeholder="Search domain…" aria-label="Search">
    <select name="service" class="input sm:w-48" aria-label="Service"><option value="">Any service</option>@foreach (['subdomain' => 'Domain ON', 'mail' => 'Mail ON', 'both' => 'Both ON', 'none' => 'Both OFF'] as $k => $l)<option value="{{ $k }}" @selected(request('service') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="status" class="input sm:w-40" aria-label="Status"><option value="">Any status</option>@foreach (\App\Models\Domain::STATUSES as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select>
    <select name="ownership" class="input sm:w-40" aria-label="Ownership"><option value="">Any owner</option><option value="platform" @selected(request('ownership') === 'platform')>Platform</option><option value="customer" @selected(request('ownership') === 'customer')>Customer</option></select>
    <button class="btn-secondary">Filter</button>
</form>

<form method="POST" action="{{ route('admin.domains.bulk.preview') }}" class="card" x-data="{ selected: [], action: '' }">
    @csrf
    <div class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
        <span class="text-sm text-slate-500"><span x-text="selected.length"></span> selected</span>
        <select name="action" x-model="action" class="input sm:w-56" aria-label="Bulk action" required>
            <option value="">Bulk action…</option>
            <optgroup label="Services"><option value="enable_subdomain">Enable Domain service</option><option value="disable_subdomain">Disable Domain service</option><option value="enable_mail">Enable Mail</option><option value="disable_mail">Disable Mail</option><option value="enable_both">Enable both</option><option value="disable_both">Disable both</option></optgroup>
            <optgroup label="Domain"><option value="pause">Pause domain</option><option value="reactivate">Reactivate domain</option><option value="assign_plans">Assign plans</option></optgroup>
        </select>
        <select name="plan_ids[]" multiple x-show="action === 'assign_plans'" x-cloak class="input sm:w-56" aria-label="Plans">@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
        <button class="btn-secondary" :disabled="!selected.length || !action">Preview</button>
    </div>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th class="w-8"><span class="sr-only">Select</span></th><th>Domain</th><th>Domain service</th><th>Mail</th><th>Status</th><th>Owner</th><th>Usage</th><th>DNS</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($domains as $d)
            <tr>
                <td><input type="checkbox" name="domains[]" value="{{ $d->id }}" x-model="selected" class="checkbox" aria-label="Select {{ $d->name }}"></td>
                <td data-label="Domain"><a href="{{ route('admin.domains.show', $d) }}" class="font-mono font-medium">{{ $d->displayName() }}</a></td>
                <td data-label="Domain service"><x-badge :status="$d->capabilities?->subdomain_enabled ? 'on' : 'off'">{{ $d->capabilities?->subdomain_enabled ? 'ON' : 'OFF' }}</x-badge></td>
                <td data-label="Mail"><x-badge :status="$d->capabilities?->mail_enabled ? 'on' : 'off'">{{ $d->capabilities?->mail_enabled ? 'ON' : 'OFF' }}</x-badge></td>
                <td data-label="Status"><x-badge :status="$d->status" /></td>
                <td data-label="Owner" class="text-xs">{{ $d->ownership === 'customer' ? ($d->owner?->email ?? 'customer') : ($d->tenant?->name ?? 'Platform') }}</td>
                <td data-label="Usage" class="text-xs">{{ $d->subdomains_count }} sub{{ $d->max_subdomains ? ' / '.$d->max_subdomains : '' }}</td>
                <td data-label="DNS" class="text-xs">{{ $d->dns_mode === 'cloudflare' ? ($d->zone ? 'CF · '.$d->zone->status : 'CF · no zone') : 'Manual' }}</td>
            </tr>
        @empty
            <tr><td colspan="8"><x-empty title="No domains" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $domains->links() }}</div>
</form>
@endsection
