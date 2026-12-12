@extends('layouts.app')
@section('title', 'Create Domain')
@section('content')
<x-page-header title="Create Domain" eyebrow="Domain" subtitle="Choose a name, an extension and a registration period." />

@if ($domains->isEmpty())
    <div class="card"><x-empty title="No domains available" text="Your plan does not include domains, or you have reached your limit."><a href="{{ route('dashboard.billing.plans') }}" class="btn-primary btn-sm">See plans</a></x-empty></div>
@else
@php
    $prices = $domains->mapWithKeys(fn ($d) => [$d->public_id => ['name' => $d->name, 'price' => (float) ($d->capabilities?->domain_price_yearly ?? 0), 'custom' => (bool) $d->allow_custom_target]]);
    $initial = old('domain', $selected ?: $domains->first()->public_id);
@endphp
<form method="POST" action="{{ route('dashboard.domains.store') }}" class="grid gap-6 lg:grid-cols-3"
      x-data="{ d: @js($initial), label: @js(old('label', $label)), years: {{ (int) old('years', 1) }}, prices: @js($prices), balance: {{ (float) $balance }}, adv: {{ old('target') ? 'true' : 'false' }},
                get p() { return this.prices[this.d] || { name: '', price: 0 } }, get total() { return (this.p.price * this.years).toFixed(2) } }">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <div class="card lg:col-span-2">
        <div class="card-body space-y-5">
            <div>
                <label for="label" class="label">Domain name <span class="text-rose-500">*</span></label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input id="label" name="label" x-model="label" class="input font-mono sm:flex-1" placeholder="yourname" maxlength="63" required autocomplete="off">
                    <select name="domain" x-model="d" class="input font-mono sm:w-64" aria-label="Extension">
                        @foreach ($domains as $d)<option value="{{ $d->public_id }}">.{{ $d->name }}</option>@endforeach
                    </select>
                </div>
                <p class="hint">Your domain: <span class="font-mono font-medium text-slate-800" x-text="(label || 'yourname').toLowerCase() + '.' + p.name"></span></p>
                @error('label')<p class="error">{{ $message }}</p>@enderror
                @error('domain')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="years" class="label">Registration period</label>
                <select id="years" name="years" x-model.number="years" class="input sm:w-64">
                    @for ($y = 1; $y <= 5; $y++)<option value="{{ $y }}">{{ $y }} {{ \Illuminate\Support\Str::plural('year', $y) }}</option>@endfor
                </select>
                @error('years')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="rounded-lg border border-slate-200">
                <button type="button" @click="adv = !adv" class="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-medium text-slate-700">
                    Where should it point? <span class="text-xs text-slate-500" x-text="adv ? 'Hide' : 'Optional'"></span>
                </button>
                <div x-show="adv" x-cloak class="space-y-4 border-t border-slate-100 p-4">
                    @if ($customTargetPlan)
                        <p class="text-sm text-slate-500">Leave empty to use our default hosting target. You can change this any time.</p>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <select name="record_type" class="input" aria-label="Record type"><option value="">Auto</option>@foreach (['A', 'AAAA', 'CNAME'] as $t)<option value="{{ $t }}" @selected(old('record_type') === $t)>{{ $t }}</option>@endforeach</select>
                            <input name="target" value="{{ old('target') }}" class="input font-mono sm:col-span-2" placeholder="203.0.113.10 or host.example.net">
                        </div>
                        @error('target')<p class="error">{{ $message }}</p>@enderror
                    @else
                        <p class="text-sm text-slate-500">Your domain will point to our default hosting target. Custom targets are available on paid plans. <a href="{{ route('dashboard.billing.plans') }}">Upgrade</a></p>
                    @endif
                </div>
            </div>
        </div>
    </div>
    <aside class="card h-fit">
        <div class="card-header"><h2 class="card-title">Order summary</h2></div>
        <div class="card-body space-y-3 text-sm">
            <div class="flex justify-between"><span class="text-slate-500">Domain</span><span class="truncate pl-3 font-mono" x-text="(label || '…').toLowerCase() + '.' + p.name"></span></div>
            <div class="flex justify-between"><span class="text-slate-500">Price per year</span><span x-text="p.price > 0 ? 'BDT ' + p.price.toFixed(2) : 'Free'"></span></div>
            <div class="flex justify-between"><span class="text-slate-500">Period</span><span x-text="years + (years > 1 ? ' years' : ' year')"></span></div>
            <div class="flex justify-between border-t border-slate-100 pt-3 text-base font-semibold"><span>Total</span><span x-text="total > 0 ? 'BDT ' + total : 'Free'"></span></div>
            <div class="flex justify-between text-slate-500"><span>Your balance</span><span>BDT {{ $balance }}</span></div>
            <template x-if="total > balance">
                <p class="rounded-md bg-amber-50 px-3 py-2 text-amber-800">Not enough balance. <a href="{{ route('dashboard.wallet') }}">Add credit</a> first.</p>
            </template>
            <button class="btn-primary w-full" :disabled="total > balance || !label">Register domain</button>
            <p class="hint text-center">Paid from your balance. Renews yearly from your balance when auto-renew is on.</p>
        </div>
    </aside>
</form>
@endif
@endsection
