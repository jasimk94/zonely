@extends('layouts.admin')
@section('title', 'Payments')
@section('content')
<x-page-header title="Payments & reconciliation" eyebrow="Billing" subtitle="A payment is completed only after server-side verification with bKash." />
<div class="mb-4 flex flex-wrap gap-2">
    @foreach ($counts as $status => $c)<a href="{{ route('admin.payments', ['status' => $status]) }}" class="no-underline"><x-badge :status="$status">{{ $status }}: {{ $c }}</x-badge></a>@endforeach
</div>
<div class="card">
    @include('admin.billing._filter', ['statuses' => ['initiated', 'pending', 'completed', 'failed', 'cancelled', 'mismatch', 'refunded'], 'search' => 'Transaction or payment ID'])
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Created</th><th>Customer</th><th>Order</th><th>Amount</th><th>Transaction</th><th>Status</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($payments as $p)
            <tr><td data-label="Created" class="text-xs">{{ $p->created_at->toDateTimeString() }}</td><td data-label="Customer" class="text-xs">{{ $p->user->email }}</td><td data-label="Order" class="font-mono text-xs">{{ $p->order->reference }}</td><td data-label="Amount">{{ $p->currency }} {{ number_format((float) $p->amount, 2) }}</td><td data-label="Transaction" class="font-mono text-xs">{{ $p->transaction_id ?? '—' }}</td><td data-label="Status"><x-badge :status="$p->status" /></td><td class="text-right"><a href="{{ route('admin.payments.show', $p) }}" class="btn-ghost btn-sm">Details</a></td></tr>
        @empty
            <tr><td colspan="7"><x-empty title="No payments" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $payments->links() }}</div>
</div>
@endsection
