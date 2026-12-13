@extends('layouts.app')
@section('title', 'Payment result')
@section('content')
@php
    $views = [
        'success' => ['emerald', 'Payment successful', 'bKash confirmed your payment and it has been applied.', 'M5 13l4 4L19 7'],
        'duplicate' => ['sky', 'Already paid', 'This payment was already confirmed earlier. It was applied only once, and you were not charged again.', 'M5 13l4 4L19 7'],
        'pending' => ['amber', 'Payment pending', 'bKash has not confirmed the payment yet. This page checks again automatically. Do not pay a second time.', 'M12 8v4l3 3M12 21a9 9 0 110-18 9 9 0 010 18z'],
        'cancelled' => ['slate', 'Payment cancelled', 'You cancelled the payment. No money was taken. You can try again.', 'M6 18L18 6M6 6l12 12'],
        'failed' => ['rose', 'Payment failed', 'bKash did not complete the payment.', 'M6 18L18 6M6 6l12 12'],
        'review' => ['amber', 'Payment under review', 'The amount bKash reported does not match the order, so nothing was applied automatically. Our team has been notified and will contact you.', 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z'],
        'unknown' => ['rose', 'Payment not found', 'We could not match this payment to an order. If money was taken from your bKash account, contact support with the bKash transaction ID.', 'M12 9v4m0 4h.01'],
    ];
    [$color, $title, $text, $icon] = $views[$state];
    $badge = ['emerald' => 'bg-emerald-100 text-emerald-700', 'sky' => 'bg-sky-100 text-sky-700', 'amber' => 'bg-amber-100 text-amber-700', 'slate' => 'bg-slate-100 text-slate-700', 'rose' => 'bg-rose-100 text-rose-700'][$color];
    $isTopup = $order?->kind === 'wallet_topup';
@endphp
@if ($state === 'pending')<meta http-equiv="refresh" content="10">@endif
<div class="mx-auto max-w-lg">
    <div class="card overflow-hidden" data-payment-state="{{ $state }}">
        <div class="flex flex-col items-center gap-3 px-6 pt-8 text-center">
            <span class="flex size-14 items-center justify-center rounded-full {{ $badge }}">
                <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
            </span>
            <h1 class="text-xl font-semibold text-slate-900">{{ $title }}</h1>
            <p class="text-sm text-slate-600">{{ $text }}@if ($state === 'failed' && $payment?->failure_reason) Reason: {{ $payment->failure_reason }}.@endif</p>
        </div>
        @if ($order)
            <dl class="m-6 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Order</dt><dd class="font-mono">{{ $order->reference }}</dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">For</dt><dd>{{ $order->title() }}</dd></div>
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Amount</dt><dd class="font-semibold">{{ $order->currency }} {{ number_format((float) $order->total, 2) }}</dd></div>
                @if ($payment?->transaction_id)<div class="flex justify-between px-4 py-2"><dt class="text-slate-500">bKash transaction ID</dt><dd class="font-mono">{{ $payment->transaction_id }}</dd></div>@endif
                @if ($payment?->gateway_payment_id)<div class="flex justify-between px-4 py-2"><dt class="text-slate-500">bKash payment ID</dt><dd class="break-all font-mono text-xs">{{ $payment->gateway_payment_id }}</dd></div>@endif
                <div class="flex justify-between px-4 py-2"><dt class="text-slate-500">Status</dt><dd><x-badge :status="$payment?->status ?? 'unknown'" /></dd></div>
            </dl>
        @endif
        <div class="flex flex-col gap-2 border-t border-slate-100 bg-slate-50 px-6 py-4 sm:flex-row sm:justify-center">
            @if (in_array($state, ['success', 'duplicate'], true))
                <a href="{{ $isTopup ? route('dashboard.wallet') : route('dashboard.billing.order.show', $order) }}" class="btn-primary">{{ $isTopup ? 'Go to wallet' : 'View order' }}</a>
                <a href="{{ route('dashboard') }}" class="btn-secondary">Dashboard</a>
            @elseif ($state === 'pending')
                <a href="{{ request()->fullUrl() }}" class="btn-primary">Check again now</a>
                <a href="{{ route('dashboard.billing.order.show', $order) }}" class="btn-secondary">View order</a>
            @elseif (in_array($state, ['cancelled', 'failed'], true))
                @if ($isTopup)
                    <a href="{{ route('dashboard.wallet') }}" class="btn-primary">Try again</a>
                @elseif ($order->status === 'pending')
                    <form method="POST" action="{{ route('dashboard.billing.pay', $order) }}">@csrf<button class="btn-primary w-full">Try again</button></form>
                @endif
                <a href="{{ route('dashboard.billing.order.show', $order) }}" class="btn-secondary">View order</a>
            @else
                <a href="{{ route('dashboard.support') }}" class="btn-primary">Contact support</a>
                <a href="{{ route('dashboard.billing') }}" class="btn-secondary">Billing</a>
            @endif
        </div>
    </div>
</div>
@endsection
