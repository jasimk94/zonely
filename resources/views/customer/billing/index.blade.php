@extends('layouts.app')
@section('title', 'Subscription')
@section('content')
<x-page-header title="Subscription" eyebrow="Billing">
    <x-slot:actions><a href="{{ route('dashboard.billing.plans') }}" class="btn-primary">Change plan</a></x-slot:actions>
</x-page-header>

@foreach ($pendingOrders as $o)
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <span>Order {{ $o->reference }} for {{ $o->plan->name }} ({{ $o->currency }} {{ number_format((float) $o->total, 2) }}) is awaiting payment.</span>
        <form method="POST" action="{{ route('dashboard.billing.pay', $o) }}">@csrf<button class="btn-primary btn-sm">Pay with bKash</button></form>
    </div>
@endforeach

@php $sub = $subscription ?? $latest; @endphp
<div class="grid gap-6 lg:grid-cols-3">
    <div class="card lg:col-span-2">
        <div class="card-header"><h2 class="card-title">Current plan</h2>@if ($sub)<x-badge :status="$sub->status" />@endif</div>
        @if ($sub)
            <dl class="grid gap-4 p-6 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Plan</dt><dd class="text-lg font-semibold text-slate-900">{{ $sub->plan->name }}</dd></div>
                <div><dt class="text-slate-500">Billing</dt><dd>{{ $sub->plan->is_free ? 'Free' : ucfirst($sub->interval) }}</dd></div>
                <div><dt class="text-slate-500">Current period</dt><dd>{{ $sub->current_period_start?->toFormattedDateString() ?? '—' }} – {{ $sub->current_period_end?->toFormattedDateString() ?? 'no end' }}</dd></div>
                <div><dt class="text-slate-500">Renewal</dt><dd>@if ($sub->plan->is_free) — @elseif ($sub->cancel_at_period_end) Ends {{ $sub->current_period_end?->toFormattedDateString() }} @else Renew manually before {{ $sub->current_period_end?->toFormattedDateString() }} @endif</dd></div>
                @if ($sub->grace_ends_at && in_array($sub->status, ['past_due', 'grace_period'], true))<div class="sm:col-span-2 rounded-lg bg-orange-50 px-3 py-2 text-orange-800">Grace period ends {{ $sub->grace_ends_at->toDayDateTimeString() }}. Existing resources keep working; new resources are blocked after that.</div>@endif
                @if ($sub->pendingPlan)<div class="sm:col-span-2 text-slate-600">Scheduled change to <strong>{{ $sub->pendingPlan->name }}</strong> at the end of this period.</div>@endif
            </dl>
            @unless ($sub->plan->is_free)
            <div class="flex flex-wrap gap-2 border-t border-slate-100 px-6 py-4">
                <a href="{{ route('dashboard.billing.checkout', [$sub->plan, 'interval' => $sub->interval]) }}" class="btn-primary btn-sm">Renew / extend</a>
                @if ($sub->cancel_at_period_end)
                    <form method="POST" action="{{ route('dashboard.billing.resume') }}">@csrf<button class="btn-secondary btn-sm">Keep my subscription</button></form>
                @elseif ($subscription)
                    <form method="POST" action="{{ route('dashboard.billing.cancel') }}" data-confirm="Cancel at the end of the current period? Your resources are kept but plan limits will drop to the free plan.">@csrf<button class="btn-ghost btn-sm text-rose-600">Cancel at period end</button></form>
                @endif
            </div>
            @endunless
        @else
            <x-empty title="No subscription" text="Choose a plan to get started."><a href="{{ route('dashboard.billing.plans') }}" class="btn-primary btn-sm">View plans</a></x-empty>
        @endif
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Recent invoices</h2><a href="{{ route('dashboard.billing.invoices') }}" class="text-sm">All</a></div>
        <ul class="divide-y divide-slate-100">
            @forelse ($invoices as $i)
                <li><a href="{{ route('dashboard.billing.invoice', $i) }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm no-underline hover:bg-slate-50"><span><span class="block font-mono text-slate-800">{{ $i->number }}</span><span class="text-xs text-slate-500">{{ $i->issued_at->toFormattedDateString() }}</span></span><span class="text-right"><span class="block font-medium text-slate-900">{{ $i->currency }} {{ number_format((float) $i->total, 2) }}</span><x-badge :status="$i->status" /></span></a></li>
            @empty
                <li class="px-5 py-6 text-sm text-slate-500">No invoices yet.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
