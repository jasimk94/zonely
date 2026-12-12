@extends('layouts.admin')
@section('title', 'Settings')
@section('content')
<x-page-header title="Settings & tax" eyebrow="System" />
<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.settings.update') }}" class="card lg:col-span-2">
        @csrf @method('PUT')
        <div class="card-header"><h2 class="card-title">Seller & invoicing</h2></div>
        <div class="grid gap-4 p-6 sm:grid-cols-2">
            <x-field name="seller_name" label="Legal seller name" :value="$values['seller_name']" required />
            <x-field name="seller_email" label="Billing email" type="email" :value="$values['seller_email']" required />
            <div class="sm:col-span-2"><label class="label" for="seller_address">Address</label><textarea id="seller_address" name="seller_address" rows="2" class="input">{{ old('seller_address', $values['seller_address']) }}</textarea></div>
            <x-field name="seller_tax_id" label="Tax / VAT ID" :value="$values['seller_tax_id']" />
            <x-field name="tax_percent" label="Tax rate (%)" type="number" step="0.01" :value="$values['tax_percent']" required hint="Applied to new orders only." />
            <x-field name="invoice_prefix" label="Invoice prefix" :value="$values['invoice_prefix']" required hint="Changing it starts a new number series; existing numbers never change." />
            <x-field name="support_email" label="Support email" type="email" :value="$values['support_email']" />
        </div>
        <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Save</button></div>
    </form>
    <div class="card self-start">
        <div class="card-header"><h2 class="card-title">Drivers (from .env)</h2></div>
        <dl class="divide-y divide-slate-100 text-sm">@foreach ($drivers as $k => $v)<div class="flex justify-between px-5 py-3"><dt class="text-slate-500">{{ $k }}</dt><dd class="font-mono">{{ $v }}</dd></div>@endforeach</dl>
        <p class="px-5 pb-4 text-xs text-slate-500">Grace period: {{ $billing['grace_days'] ?? '—' }} days. Secrets are configured in the environment, never in the database UI.</p>
    </div>
</div>
@endsection
