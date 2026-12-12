@extends('layouts.app')
@section('title', 'Wallet')
@section('content')
<x-page-header title="Wallet" eyebrow="Billing" subtitle="Add credit and pay for any service from your balance." />

<div class="grid gap-6 lg:grid-cols-3">
    <div class="card overflow-hidden lg:col-span-1">
        <div class="bg-gradient-to-br from-brand to-brand-accent p-6 text-white">
            <p class="text-sm opacity-80">Available balance</p>
            <p class="mt-1 text-3xl font-semibold tracking-tight">BDT {{ number_format((float) $balance, 2) }}</p>
            <p class="mt-4 text-xs opacity-80">Total added: BDT {{ number_format((float) $totals['in'], 2) }} · Spent: BDT {{ number_format((float) $totals['out'], 2) }}</p>
        </div>
        <form method="POST" action="{{ route('dashboard.wallet.topup') }}" class="card-body space-y-4" x-data="{ amount: '{{ old('amount', '500') }}' }">
            @csrf
            <p class="font-medium text-slate-900">Add Credit</p>
            <div class="grid grid-cols-4 gap-2">
                @foreach ([100, 500, 1000, 2000] as $a)
                    <button type="button" @click="amount = '{{ $a }}'" class="rounded-lg border px-2 py-2 text-sm font-medium" :class="amount == '{{ $a }}' ? 'border-brand bg-brand/5 text-brand' : 'border-slate-200 text-slate-700'">{{ $a }}</button>
                @endforeach
            </div>
            <div>
                <label for="amount" class="label">Amount (BDT)</label>
                <input id="amount" name="amount" type="number" step="0.01" min="{{ $min }}" max="{{ $max }}" x-model="amount" class="input" required>
                <p class="hint">Between BDT {{ number_format((float) $min) }} and BDT {{ number_format((float) $max) }}.</p>
                @error('amount')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary w-full">Pay with bKash</button>
            <p class="hint text-center">Your balance is credited only after bKash confirms the payment.</p>
        </form>
    </div>

    <div class="card lg:col-span-2">
        <div class="card-header flex flex-wrap items-center justify-between gap-2">
            <h2 class="card-title">Transaction history</h2>
            <div class="flex gap-1 text-sm">
                @foreach (['' => 'All', 'in' => 'Added', 'out' => 'Spent'] as $k => $l)
                    <a href="{{ route('dashboard.wallet', $k ? ['type' => $k] : []) }}" class="rounded-md px-2.5 py-1 no-underline {{ request('type', '') === $k ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">{{ $l }}</a>
                @endforeach
            </div>
        </div>
        @if ($transactions->isEmpty())
            <x-empty title="No transactions yet" text="Add credit to start paying for services from your balance." />
        @else
            <div class="table-wrap"><table class="table" data-stack>
                <thead><tr><th>Date</th><th>Description</th><th class="text-right">Amount</th><th class="text-right">Balance</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach ($transactions as $t)
                    <tr>
                        <td data-label="Date" class="whitespace-nowrap text-xs text-slate-500">{{ $t->created_at->format('M j, Y H:i') }}</td>
                        <td data-label="Description" class="text-sm">{{ $t->description }}</td>
                        <td data-label="Amount" class="whitespace-nowrap text-right font-medium {{ $t->isCredit() ? 'text-emerald-600' : 'text-slate-900' }}">{{ $t->isCredit() ? '+' : '−' }}{{ number_format(abs((float) $t->amount), 2) }}</td>
                        <td data-label="Balance" class="whitespace-nowrap text-right text-sm text-slate-500">{{ number_format((float) $t->balance_after, 2) }}</td>
                        <td class="text-right"><a href="{{ route('dashboard.wallet.show', $t) }}" class="btn-ghost btn-sm">Details</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="p-4">{{ $transactions->links() }}</div>
        @endif
    </div>
</div>

@if ($pendingTopups->isNotEmpty())
<div class="card mt-6">
    <div class="card-header"><h2 class="card-title">Recent top-ups</h2></div>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Reference</th><th>Amount</th><th>Payment status</th><th>Date</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($pendingTopups as $o)
            @php $p = $o->payments->sortByDesc('id')->first(); @endphp
            <tr>
                <td data-label="Reference" class="font-mono text-xs">{{ $o->reference }}</td>
                <td data-label="Amount">BDT {{ $o->total }}</td>
                <td data-label="Payment status"><x-badge :status="$o->status === 'paid' ? 'completed' : ($p?->status ?? $o->status)" /></td>
                <td data-label="Date" class="text-xs text-slate-500">{{ $o->created_at->format('M j, Y H:i') }}</td>
                <td class="text-right"><a href="{{ route('dashboard.billing.order.show', $o) }}" class="btn-ghost btn-sm">View</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div>
@endif
@endsection
