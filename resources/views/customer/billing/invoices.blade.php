@extends('layouts.app')
@section('title', 'Invoices')
@section('content')
<x-page-header title="Invoices" eyebrow="Billing" />
<div class="card">
    @if ($invoices->isEmpty())
        <x-empty title="No invoices yet" />
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Number</th><th>Type</th><th>Issued</th><th>Total</th><th>Status</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($invoices as $i)
                <tr>
                    <td data-label="Number"><a href="{{ route('dashboard.billing.invoice', $i) }}" class="font-mono">{{ $i->number }}</a></td>
                    <td data-label="Type">{{ $i->type === 'credit_note' ? 'Credit note' : 'Invoice' }}</td>
                    <td data-label="Issued">{{ $i->issued_at->toFormattedDateString() }}</td>
                    <td data-label="Total" class="font-medium">{{ $i->currency }} {{ number_format((float) $i->total, 2) }}</td>
                    <td data-label="Status"><x-badge :status="$i->status" /></td>
                    <td class="text-right whitespace-nowrap"><a href="{{ route('dashboard.billing.invoice', $i) }}" class="btn-ghost btn-sm">View</a><a href="{{ route('dashboard.billing.invoice.pdf', $i) }}" class="btn-ghost btn-sm">PDF</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $invoices->links() }}</div>
    @endif
</div>
@endsection
