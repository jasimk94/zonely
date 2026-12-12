@extends('layouts.app')
@section('title', 'Transaction')
@section('content')
<div class="mb-2"><a href="{{ route('dashboard.wallet') }}" class="text-sm text-slate-500 no-underline hover:text-slate-700">← Wallet</a></div>
<x-page-header title="Transaction details" eyebrow="Wallet" />
<div class="card max-w-2xl">
    <div class="card-body flex items-center justify-between">
        <div><p class="text-sm text-slate-500">{{ $tx->isCredit() ? 'Credit' : 'Debit' }}</p><p class="text-3xl font-semibold {{ $tx->isCredit() ? 'text-emerald-600' : 'text-slate-900' }}">{{ $tx->isCredit() ? '+' : '−' }}BDT {{ number_format(abs((float) $tx->amount), 2) }}</p></div>
        <x-badge :status="$tx->status" />
    </div>
    <dl class="divide-y divide-slate-100 border-t border-slate-100 text-sm">
        <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Transaction ID</dt><dd class="font-mono text-xs">{{ $tx->public_id }}</dd></div>
        <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Date</dt><dd>{{ $tx->created_at->toDayDateTimeString() }}</dd></div>
        <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Description</dt><dd class="text-right">{{ $tx->description }}</dd></div>
        <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Service</dt><dd>{{ \Illuminate\Support\Str::of($tx->service)->replace('_', ' ')->ucfirst() }}</dd></div>
        <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Balance after</dt><dd>BDT {{ number_format((float) $tx->balance_after, 2) }}</dd></div>
        @if ($tx->payment)
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Payment</dt><dd>{{ ucfirst($tx->payment->gateway) }} · <span class="font-mono text-xs">{{ $tx->payment->transaction_id }}</span></dd></div>
        @endif
        @if ($tx->order)
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Order</dt><dd><a href="{{ route('dashboard.billing.order.show', $tx->order) }}" class="font-mono text-xs">{{ $tx->order->reference }}</a></dd></div>
            @if ($tx->order->invoice)
                <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Invoice</dt><dd><a href="{{ route('dashboard.billing.invoice', $tx->order->invoice) }}">{{ $tx->order->invoice->number }}</a></dd></div>
            @endif
        @endif
    </dl>
</div>
@endsection
