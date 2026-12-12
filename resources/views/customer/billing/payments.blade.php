@extends('layouts.app')
@section('title', 'Payment history')
@section('content')
<x-page-header title="Payment history" eyebrow="Billing" />
<div class="card">
    @if ($payments->isEmpty())
        <x-empty title="No payments yet" />
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Date</th><th>Order</th><th>Plan</th><th>Amount</th><th>Method</th><th>Transaction</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($payments as $p)
                <tr>
                    <td data-label="Date" class="text-xs">{{ $p->created_at->toDayDateTimeString() }}</td>
                    <td data-label="Order"><a href="{{ route('dashboard.billing.order.show', $p->order) }}" class="font-mono text-xs">{{ $p->order->reference }}</a></td>
                    <td data-label="Plan">{{ $p->order->plan->name }} · {{ $p->order->interval }}</td>
                    <td data-label="Amount" class="font-medium">{{ $p->currency }} {{ number_format((float) $p->amount, 2) }}@if ((float) $p->refunded_amount > 0)<span class="block text-xs text-indigo-600">refunded {{ number_format((float) $p->refunded_amount, 2) }}</span>@endif</td>
                    <td data-label="Method">{{ $p->gateway === 'fake' ? 'bKash (test)' : 'bKash' }}</td>
                    <td data-label="Transaction" class="font-mono text-xs">{{ $p->transaction_id ?? '—' }}</td>
                    <td data-label="Status"><x-badge :status="$p->status" /></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $payments->links() }}</div>
    @endif
</div>
@endsection
