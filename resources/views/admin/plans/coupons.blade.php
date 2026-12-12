@extends('layouts.admin')
@section('title', 'Coupons')
@section('content')
<x-page-header title="Coupons" eyebrow="Billing" />
<div class="grid gap-6 lg:grid-cols-3">
    <div class="card lg:col-span-2"><div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Code</th><th>Discount</th><th>Redemptions</th><th>Ends</th><th>Status</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($coupons as $c)
            <tr><td data-label="Code" class="font-mono">{{ $c->code }}</td><td data-label="Discount">{{ $c->type === 'percent' ? (float) $c->value.'%' : number_format((float) $c->value, 2) }}</td><td data-label="Redemptions">{{ $c->redemptions }}{{ $c->max_redemptions ? ' / '.$c->max_redemptions : '' }}</td><td data-label="Ends" class="text-xs">{{ $c->ends_at?->toFormattedDateString() ?? '—' }}</td><td data-label="Status"><x-badge :status="$c->is_active ? 'active' : 'paused'" /></td>
            <td class="text-right"><form method="POST" action="{{ route('admin.coupons.toggle', $c) }}">@csrf<button class="btn-ghost btn-sm">{{ $c->is_active ? 'Disable' : 'Enable' }}</button></form></td></tr>
        @empty
            <tr><td colspan="6"><x-empty title="No coupons" /></td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <form method="POST" action="{{ route('admin.coupons.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <h2 class="card-title">New coupon</h2>
        <x-field name="code" label="Code" required />
        <div class="grid grid-cols-2 gap-3"><div><label class="label" for="type">Type</label><select id="type" name="type" class="input"><option value="percent">Percent</option><option value="fixed">Fixed amount</option></select></div><x-field name="value" label="Value" type="number" step="0.01" required /></div>
        <x-field name="max_redemptions" label="Max redemptions" type="number" />
        <x-field name="ends_at" label="Ends" type="date" />
        <div><label class="label" for="plan_ids">Limit to plans</label><select id="plan_ids" name="plan_ids[]" multiple class="input h-24">@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
        <button class="btn-primary w-full">Create coupon</button>
    </form>
</div>
@endsection
