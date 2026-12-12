@extends('layouts.app')
@section('title', 'Create Mail')
@section('content')
<x-page-header title="Create Mail" eyebrow="Mail" subtitle="Create a mailbox with webmail, or an address that forwards to another inbox." />

@if ($domains->isEmpty())
    <div class="card"><x-empty title="Email is not available right now" text="Your plan does not include email accounts, or you have reached your limit."><a href="{{ route('dashboard.billing.plans') }}" class="btn-primary btn-sm">See plans</a></x-empty></div>
@else
@php
    $info = $domains->mapWithKeys(fn ($d) => [$d->public_id => ['name' => $d->name, 'price' => (float) ($d->capabilities?->mailbox_price_yearly ?? 0), 'products' => $d->mail_products]]);
    $initial = old('domain', $selected ?: $domains->first()->public_id);
@endphp
<form method="POST" action="{{ route('dashboard.mail.store') }}" class="grid gap-6 lg:grid-cols-3"
      x-data="{ d: @js($initial), type: @js(old('type', 'mailbox')), local: @js(old('local_part', '')), years: {{ (int) old('years', 1) }}, info: @js($info), balance: {{ (float) $balance }},
                get i() { return this.info[this.d] || { name: '', price: 0, products: [] } }, get total() { return (this.i.price * this.years).toFixed(2) } }"
      x-init="$watch('d', () => { if (!i.products.includes(type)) type = i.products[0] })">
    @csrf
    <div class="card lg:col-span-2">
        <div class="card-body space-y-5">
            <div>
                <span class="label">Account type</span>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-4" :class="type === 'mailbox' ? 'border-brand bg-brand/5' : 'border-slate-200'" x-show="i.products.includes('mailbox')">
                        <input type="radio" name="type" value="mailbox" x-model="type" class="mt-1"><span><span class="block font-medium">Mailbox</span><span class="block text-sm text-slate-500">Inbox, sending and webmail.</span></span>
                    </label>
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-4" :class="type === 'forwarding' ? 'border-brand bg-brand/5' : 'border-slate-200'" x-show="i.products.includes('forwarding')">
                        <input type="radio" name="type" value="forwarding" x-model="type" class="mt-1"><span><span class="block font-medium">Forwarding</span><span class="block text-sm text-slate-500">Passes mail on to another address.</span></span>
                    </label>
                </div>
            </div>
            <div>
                <label for="local_part" class="label">Email address <span class="text-rose-500">*</span></label>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <input id="local_part" name="local_part" x-model="local" class="input font-mono sm:flex-1" placeholder="you" maxlength="64" required autocomplete="off">
                    <span class="hidden text-slate-400 sm:inline">@</span>
                    <select name="domain" x-model="d" class="input font-mono sm:w-64" aria-label="Domain">@foreach ($domains as $d)<option value="{{ $d->public_id }}">{{ $d->name }}</option>@endforeach</select>
                </div>
                <p class="hint">Your address: <span class="font-mono font-medium text-slate-800" x-text="(local || 'you').toLowerCase() + '@' + i.name"></span></p>
                @error('local_part')<p class="error">{{ $message }}</p>@enderror @error('domain')<p class="error">{{ $message }}</p>@enderror @error('type')<p class="error">{{ $message }}</p>@enderror
            </div>
            <template x-if="type === 'mailbox'">
                <div class="space-y-4">
                    <x-field name="display_name" label="Your name (shown to recipients)" placeholder="Jane Doe" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-field name="password" type="password" label="Password" required autocomplete="new-password" hint="At least 10 characters with letters and numbers." />
                        <x-field name="password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />
                    </div>
                </div>
            </template>
            <template x-if="type === 'forwarding'">
                <x-field name="forward_to" type="email" label="Forward to" placeholder="you@gmail.com" required />
            </template>
            <div><label for="years" class="label">Period</label><select id="years" name="years" x-model.number="years" class="input sm:w-64">@for ($y = 1; $y <= 5; $y++)<option value="{{ $y }}">{{ $y }} {{ \Illuminate\Support\Str::plural('year', $y) }}</option>@endfor</select></div>
        </div>
    </div>
    <aside class="card h-fit">
        <div class="card-header"><h2 class="card-title">Summary</h2></div>
        <div class="card-body space-y-3 text-sm">
            <div class="flex justify-between"><span class="text-slate-500">Price per year</span><span x-text="i.price > 0 ? 'BDT ' + i.price.toFixed(2) : 'Included in plan'"></span></div>
            <div class="flex justify-between border-t border-slate-100 pt-3 text-base font-semibold"><span>Total</span><span x-text="total > 0 ? 'BDT ' + total : 'Free'"></span></div>
            <div class="flex justify-between text-slate-500"><span>Your balance</span><span>BDT {{ $balance }}</span></div>
            <template x-if="total > balance"><p class="rounded-md bg-amber-50 px-3 py-2 text-amber-800">Not enough balance. <a href="{{ route('dashboard.wallet') }}">Add credit</a>.</p></template>
            @error('balance')<p class="error">{{ $message }}</p>@enderror
            <button class="btn-primary w-full" :disabled="total > balance || !local">Create email account</button>
        </div>
    </aside>
</form>
@endif
@endsection
