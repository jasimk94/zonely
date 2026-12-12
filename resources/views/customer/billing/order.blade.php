@extends('layouts.app')
@section('title', 'Order '.$order->reference)
@section('content')
<x-page-header :title="'Order '.$order->reference" eyebrow="Billing" />
<div class="card max-w-2xl">
    <div class="card-header"><h2 class="card-title">{{ $order->title() }}</h2><x-badge :status="$order->status" /></div>
    <dl class="grid gap-4 p-6 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">Total</dt><dd class="text-lg font-semibold">{{ $order->currency }} {{ number_format((float) $order->total, 2) }}</dd></div>
        <div><dt class="text-slate-500">Created</dt><dd>{{ $order->created_at->toDayDateTimeString() }}</dd></div>
        @if ($order->status === 'pending')<div><dt class="text-slate-500">Expires</dt><dd>{{ $order->expires_at?->diffForHumans() }}</dd></div>@endif
    </dl>
    @if ($order->status === 'pending')
        <div class="rounded-none border-y border-amber-100 bg-amber-50 px-6 py-3 text-sm text-amber-800">We're waiting for bKash to confirm this payment. If you already paid, this page updates once the payment is verified.</div>
        <div class="flex justify-end gap-2 px-6 py-4">@if ($order->kind !== 'wallet_topup')<form method="POST" action="{{ route('dashboard.billing.pay-wallet', $order) }}">@csrf<button class="btn-secondary">Pay from balance</button></form>@endif<form method="POST" action="{{ route('dashboard.billing.pay', $order) }}">@csrf<button class="btn-primary">Pay with bKash</button></form></div>
    @elseif ($order->status === 'paid')
        <div class="flex justify-between gap-2 border-t border-slate-100 px-6 py-4 text-sm"><span class="text-emerald-700">Payment verified. Your plan is active.</span>@if ($order->invoice)<a href="{{ route('dashboard.billing.invoice', $order->invoice) }}" class="btn-secondary btn-sm">View invoice</a>@endif</div>
    @endif
    @if ($order->payments->isNotEmpty())
        <div class="table-wrap border-t border-slate-100"><table class="table" data-stack>
            <thead><tr><th>Attempt</th><th>Status</th><th>Transaction</th><th>Message</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($order->payments as $p)
                <tr><td data-label="Attempt" class="text-xs">{{ $p->created_at->toDayDateTimeString() }}</td><td data-label="Status"><x-badge :status="$p->status" /></td><td data-label="Transaction" class="font-mono text-xs">{{ $p->transaction_id ?? '—' }}</td><td data-label="Message" class="text-xs text-slate-500">{{ $p->failure_reason ?? '' }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>
@endsection
