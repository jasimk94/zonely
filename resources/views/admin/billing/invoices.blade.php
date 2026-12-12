@extends('layouts.admin')
@section('title', 'Invoices')
@section('content')
<x-page-header title="Invoices" eyebrow="Billing" subtitle="Invoice numbers are sequential and never reused. Issued invoices are immutable; corrections use credit notes.">
    <x-slot:actions><a href="{{ route('admin.invoices.export', request()->query()) }}" class="btn-secondary">Export CSV</a></x-slot:actions>
</x-page-header>
<div class="card">
    <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:flex-wrap">
        <input name="q" value="{{ request('q') }}" class="input sm:w-48" placeholder="Number" aria-label="Number">
        <select name="status" class="input sm:w-36" aria-label="Status"><option value="">Any status</option>@foreach (['paid', 'unpaid', 'refunded', 'void'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select>
        <select name="type" class="input sm:w-36" aria-label="Type"><option value="">Any type</option><option value="invoice" @selected(request('type') === 'invoice')>Invoice</option><option value="credit_note" @selected(request('type') === 'credit_note')>Credit note</option></select>
        <input type="date" name="from" value="{{ request('from') }}" class="input sm:w-40" aria-label="From"><input type="date" name="to" value="{{ request('to') }}" class="input sm:w-40" aria-label="To">
        <button class="btn-secondary">Filter</button>
    </form>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Number</th><th>Type</th><th>Customer</th><th>Issued</th><th>Total</th><th>Status</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($invoices as $i)
            <tr><td data-label="Number" class="font-mono">{{ $i->number }}</td><td data-label="Type">{{ $i->type === 'credit_note' ? 'Credit note' : 'Invoice' }}</td><td data-label="Customer" class="text-xs">{{ $i->customer_snapshot['email'] ?? '' }}</td><td data-label="Issued" class="text-xs">{{ $i->issued_at->toDateString() }}</td><td data-label="Total">{{ $i->currency }} {{ number_format((float) $i->total, 2) }}</td><td data-label="Status"><x-badge :status="$i->status" /></td><td class="text-right whitespace-nowrap"><a href="{{ route('admin.invoices.show', $i) }}" class="btn-ghost btn-sm">View</a><a href="{{ route('admin.invoices.pdf', $i) }}" class="btn-ghost btn-sm">PDF</a></td></tr>
        @empty
            <tr><td colspan="7"><x-empty title="No invoices" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $invoices->links() }}</div>
</div>
@endsection
