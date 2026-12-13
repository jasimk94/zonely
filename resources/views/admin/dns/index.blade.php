@extends('layouts.admin')
@section('title', 'DNS records')
@section('content')
<x-page-header title="DNS records & history" eyebrow="Domains & DNS" subtitle="Every record the platform manages, with its provider status." />
<div class="card mb-6">
    <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
        <input name="q" value="{{ request('q') }}" class="input sm:flex-1" placeholder="Record name…" aria-label="Search">
        <select name="purpose" class="input sm:w-48" aria-label="Purpose"><option value="">Any purpose</option>@foreach (['subdomain', 'custom', 'mail_mx', 'mail_spf', 'mail_dkim', 'mail_dmarc', 'mail_verification', 'verification'] as $p)<option @selected(request('purpose') === $p)>{{ $p }}</option>@endforeach</select>
        <select name="status" class="input sm:w-40" aria-label="Status"><option value="">Any status</option>@foreach (['pending', 'active', 'failed', 'deleted'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select>
        <button class="btn-secondary">Filter</button>
    </form>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Name</th><th>Type</th><th>Content</th><th>Purpose</th><th>Domain</th><th>Status</th><th>Updated</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($records as $r)
            <tr>
                <td data-label="Name" class="font-mono text-xs">{{ $r->name }}</td><td data-label="Type" class="font-mono">{{ $r->type }}</td>
                <td data-label="Content" class="max-w-xs truncate font-mono text-xs" title="{{ $r->content }}">{{ $r->content }}</td>
                <td data-label="Purpose" class="text-xs">{{ $r->purpose }}@if ($r->is_critical) <span class="text-rose-600">critical</span>@endif</td>
                <td data-label="Domain" class="text-xs">@if ($r->domain)<a href="{{ route('admin.domains.show', $r->domain) }}">{{ $r->domain->name }}</a>@endif</td>
                <td data-label="Status"><x-badge :status="$r->status" />@if ($r->last_error)<span class="block max-w-[12rem] truncate text-xs text-rose-600" title="{{ $r->last_error }}">{{ $r->last_error }}</span>@endif</td>
                <td data-label="Updated" class="text-xs">{{ $r->updated_at->diffForHumans() }}</td>
            </tr>
        @empty
            <tr><td colspan="7"><x-empty title="No records" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $records->links() }}</div>
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title">Recent DNS changes</h2></div>
    <ul class="divide-y divide-slate-100 text-sm">@forelse ($history as $h)<li class="flex flex-wrap justify-between gap-x-3 gap-y-0.5 px-5 py-2.5"><span class="font-mono text-xs">{{ $h->action }} {{ $h->metadata['name'] ?? $h->metadata['fqdn'] ?? '' }}</span><span class="shrink-0 text-xs text-slate-500">{{ $h->actor?->name ?? 'system' }} · {{ $h->created_at->diffForHumans() }}</span></li>@empty<li class="px-5 py-4 text-slate-500">No changes.</li>@endforelse</ul>
</div>
@endsection
