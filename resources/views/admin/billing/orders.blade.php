@extends('layouts.admin')
@section('title', 'Orders')
@section('content')
<x-page-header title="Orders" eyebrow="Billing" />
<div class="card">
    @include('admin.billing._filter', ['statuses' => ['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded'], 'search' => 'Reference'])
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Reference</th><th>Customer</th><th>Plan</th><th>Kind</th><th>Total</th><th>Status</th><th>Created</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($orders as $o)
            <tr><td data-label="Reference" class="font-mono text-xs">{{ $o->reference }}</td><td data-label="Customer"><a href="{{ route('admin.customers.show', $o->user) }}">{{ $o->user->email }}</a></td><td data-label="Plan">{{ $o->plan->name }} · {{ $o->interval }}</td><td data-label="Kind">{{ $o->kind }}</td><td data-label="Total">{{ $o->currency }} {{ number_format((float) $o->total, 2) }}</td><td data-label="Status"><x-badge :status="$o->status" /></td><td data-label="Created" class="text-xs">{{ $o->created_at->toDateTimeString() }}</td></tr>
        @empty
            <tr><td colspan="7"><x-empty title="No orders" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $orders->links() }}</div>
</div>
@endsection
