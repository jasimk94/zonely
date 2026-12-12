@extends('layouts.admin')
@section('title', 'Audit trail')
@section('content')
<x-page-header title="Audit trail" eyebrow="System" subtitle="Append-only record of administrative and security-relevant actions. Secrets are redacted." />
<div class="card">
    <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
        <input name="action" value="{{ request('action') }}" class="input sm:flex-1" placeholder="Action prefix, e.g. domain." aria-label="Action">
        <input name="actor" value="{{ request('actor') }}" class="input sm:w-56" placeholder="Actor email" aria-label="Actor">
        <input name="target" value="{{ request('target') }}" class="input sm:w-40" placeholder="Target type" aria-label="Target type">
        <button class="btn-secondary">Filter</button>
    </form>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Target</th><th>Details</th><th>IP</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($logs as $l)
            <tr>
                <td data-label="When" class="text-xs">{{ $l->created_at->toDateTimeString() }}</td>
                <td data-label="Actor" class="text-xs">{{ $l->actor?->email ?? 'system' }}</td>
                <td data-label="Action" class="font-mono text-xs">{{ $l->action }}</td>
                <td data-label="Target" class="text-xs">{{ $l->target_type }}{{ $l->target_id ? ' #'.$l->target_id : '' }}</td>
                <td data-label="Details" class="max-w-md"><details><summary class="cursor-pointer text-xs text-slate-500">view</summary><pre class="mt-1 max-h-48 overflow-auto whitespace-pre-wrap rounded bg-slate-50 p-2 text-[11px]">{{ json_encode($l->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details></td>
                <td data-label="IP" class="text-xs">{{ $l->ip_address }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="p-4">{{ $logs->links() }}</div>
</div>
@endsection
