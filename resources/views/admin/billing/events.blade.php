@extends('layouts.admin')
@section('title', 'bKash events')
@section('content')
<x-page-header title="Payment gateway events" eyebrow="Billing" subtitle="Each callback and query is stored once (idempotency key) and processed at most once." />
<div class="card">
    @include('admin.billing._filter', ['statuses' => ['received', 'processed', 'ignored', 'failed']])
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Received</th><th>Type</th><th>Event key</th><th>Payment</th><th>Status</th><th>Payload</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($events as $e)
            <tr><td data-label="Received" class="text-xs">{{ $e->created_at->toDateTimeString() }}</td><td data-label="Type" class="font-mono text-xs">{{ $e->type }}</td><td data-label="Key" class="max-w-[10rem] truncate font-mono text-xs" title="{{ $e->event_key }}">{{ $e->event_key }}</td><td data-label="Payment">@if ($e->payment)<a href="{{ route('admin.payments.show', $e->payment) }}">#{{ $e->payment->id }}</a>@endif</td><td data-label="Status"><x-badge :status="$e->status" />@if ($e->error)<span class="block text-xs text-rose-600">{{ $e->error }}</span>@endif</td>
            <td data-label="Payload"><details><summary class="cursor-pointer text-xs text-slate-500">view</summary><pre class="mt-1 max-h-48 max-w-md overflow-auto whitespace-pre-wrap rounded bg-slate-50 p-2 text-[11px]">{{ json_encode($e->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details></td></tr>
        @empty
            <tr><td colspan="6"><x-empty title="No events" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $events->links() }}</div>
</div>
@endsection
