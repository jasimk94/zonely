@extends(($admin ?? false) ? 'layouts.admin' : 'layouts.app')
@section('title', $invoice->number)
@section('content')
<x-page-header :title="($invoice->type === 'credit_note' ? 'Credit note ' : 'Invoice ').$invoice->number" eyebrow="Billing">
    <x-slot:actions>
        <a href="{{ ($admin ?? false) ? route('admin.invoices.pdf', $invoice) : route('dashboard.billing.invoice.pdf', $invoice) }}" class="btn-primary">Download PDF</a>
        @if (($admin ?? false) && $invoice->status === 'unpaid')
            <form method="POST" action="{{ route('admin.invoices.paid', $invoice) }}" data-confirm="Mark this invoice as paid manually?">@csrf<button class="btn-secondary">Mark paid</button></form>
            <form method="POST" action="{{ route('admin.invoices.void', $invoice) }}" data-confirm="Void this invoice? The number is kept; voided invoices cannot be reused.">@csrf<button class="btn-ghost text-rose-600">Void</button></form>
        @endif
    </x-slot:actions>
</x-page-header>
@php $seller = $invoice->seller_snapshot ?? []; $cust = $invoice->customer_snapshot ?? []; @endphp
<div class="card max-w-4xl">
    <div class="grid gap-6 border-b border-slate-100 p-6 sm:grid-cols-3">
        <div><p class="text-xs uppercase tracking-wide text-slate-400">From</p><p class="mt-1 font-medium">{{ $seller['brand'] ?? $seller['name'] ?? '' }}</p>@if (! empty($seller['brand']))<p class="text-xs text-slate-500">Billed by {{ $seller['name'] }}</p>@endif<p class="text-sm text-slate-600">{{ $seller['address'] ?? '' }}</p><p class="text-sm text-slate-600">{{ $seller['email'] ?? '' }}</p></div>
        <div><p class="text-xs uppercase tracking-wide text-slate-400">Bill to</p><p class="mt-1 font-medium">{{ $cust['name'] ?? '' }}</p><p class="text-sm text-slate-600">{{ $cust['company'] ?? '' }}</p><p class="text-sm text-slate-600">{{ $cust['email'] ?? '' }}</p><p class="text-sm text-slate-600">{{ $cust['address'] ?? '' }}</p></div>
        <div class="text-sm sm:text-right"><x-badge :status="$invoice->status" /><p class="mt-2 text-slate-600">Issued {{ $invoice->issued_at->toFormattedDateString() }}</p>@if ($invoice->paid_at)<p class="text-slate-600">Paid {{ $invoice->paid_at->toFormattedDateString() }}</p>@endif<p class="text-slate-600">{{ $invoice->payment_method ?? '' }} {{ $invoice->gateway_reference ? '· '.$invoice->gateway_reference : '' }}</p></div>
    </div>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Description</th><th>Period</th><th class="text-right">Qty</th><th class="text-right">Unit</th><th class="text-right">Amount</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($invoice->items as $item)
            <tr><td data-label="Description" class="whitespace-normal">{{ $item->description }}</td><td data-label="Period" class="text-xs">{{ $item->period_start?->toDateString() }}{{ $item->period_end ? ' – '.$item->period_end->toDateString() : '' }}</td><td data-label="Qty" class="sm:text-right">{{ $item->quantity }}</td><td data-label="Unit" class="sm:text-right">{{ number_format((float) $item->unit_price, 2) }}</td><td data-label="Amount" class="sm:text-right">{{ number_format((float) $item->amount, 2) }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <dl class="ml-auto max-w-xs space-y-1.5 p-6 text-sm">
        <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd>{{ number_format((float) $invoice->subtotal, 2) }}</dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd>-{{ number_format((float) $invoice->discount, 2) }}</dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Tax</dt><dd>{{ number_format((float) $invoice->tax, 2) }}</dd></div>
        <div class="flex justify-between border-t border-slate-100 pt-2 text-base font-semibold"><dt>Total</dt><dd>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</dd></div>
    </dl>
</div>
@endsection
