@extends('layouts.admin')
@section('title', 'Payment')
@section('content')
<x-page-header :title="'Payment for '.$payment->order->reference" eyebrow="Billing"><x-slot:actions><x-badge :status="$payment->status" /></x-slot:actions></x-page-header>
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="card">
            <dl class="grid gap-4 p-6 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Customer</dt><dd><a href="{{ route('admin.customers.show', $payment->user) }}">{{ $payment->user->email }}</a></dd></div>
                <div><dt class="text-slate-500">Plan</dt><dd>{{ $payment->order->plan->name }} · {{ $payment->order->interval }}</dd></div>
                <div><dt class="text-slate-500">Amount</dt><dd>{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }} (order total {{ number_format((float) $payment->order->total, 2) }})</dd></div>
                <div><dt class="text-slate-500">Refunded</dt><dd>{{ number_format((float) $payment->refunded_amount, 2) }}</dd></div>
                <div><dt class="text-slate-500">Gateway payment ID</dt><dd class="font-mono text-xs">{{ $payment->gateway_payment_id ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Transaction ID</dt><dd class="font-mono text-xs">{{ $payment->transaction_id ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Verified</dt><dd>{{ $payment->verified_at?->toDayDateTimeString() ?? 'no' }}</dd></div>
                <div><dt class="text-slate-500">Invoice</dt><dd>@if ($payment->order->invoice)<a href="{{ route('admin.invoices.show', $payment->order->invoice) }}" class="font-mono">{{ $payment->order->invoice->number }}</a>@else — @endif</dd></div>
                @if ($payment->failure_reason)<div class="sm:col-span-2 rounded bg-rose-50 px-3 py-2 text-rose-700">{{ $payment->failure_reason }}</div>@endif
            </dl>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Gateway events</h2></div>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse ($payment->events as $e)
                    <li class="px-5 py-3"><div class="flex justify-between"><span class="font-mono text-xs">{{ $e->type }}</span><x-badge :status="$e->status" /></div><p class="text-xs text-slate-500">{{ $e->created_at->toDateTimeString() }} · {{ $e->ip_address }} {{ $e->error ? '· '.$e->error : '' }}</p></li>
                @empty
                    <li class="px-5 py-4 text-slate-500">No events.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.payments.reconcile', $payment) }}" class="card card-body space-y-2">@csrf<h2 class="card-title">Reconcile</h2><p class="text-xs text-slate-500">Query bKash for the current status and apply it. Safe to repeat.</p><button class="btn-secondary w-full">Query bKash now</button></form>
        @if ($payment->status === 'completed' && (float) $payment->refunded_amount < (float) $payment->amount)
            <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" class="card card-body space-y-3" data-confirm="Issue this refund through bKash? A credit note will be created.">
                @csrf
                <h2 class="card-title">Refund</h2>
                <x-field name="amount" label="Amount" type="number" step="0.01" :value="number_format((float) $payment->amount - (float) $payment->refunded_amount, 2, '.', '')" required />
                <x-field name="reason" label="Reason" required />
                <button class="btn-danger w-full">Refund</button>
            </form>
        @endif
    </div>
</div>
@endsection
