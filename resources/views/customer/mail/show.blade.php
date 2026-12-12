@extends('layouts.app')
@section('title', $mailbox->address)
@section('content')
<div class="mb-2"><a href="{{ route('dashboard.mail') }}" class="text-sm text-slate-500 no-underline hover:text-slate-700">← My Mail</a></div>
<x-page-header :title="$mailbox->address" eyebrow="Mail account" :subtitle="$mailbox->type === 'forwarding' ? 'Forwards to '.$mailbox->forward_to : ($mailbox->display_name ?: null)">
    <x-slot:actions>
        <x-badge :status="$mailbox->status" />
        @if ($mailbox->canSignIn())<a href="{{ route('dashboard.mail.open', $mailbox) }}" target="_blank" rel="noopener" class="btn-primary">Manage Mail</a>@endif
    </x-slot:actions>
</x-page-header>

@if ($mailbox->status === 'pending')
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">We're creating this account. Refresh in a few seconds.</div>
@elseif ($mailbox->status === 'expired')
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">This account has expired. Its mail is kept, but it does not receive mail or allow sign-in until you renew it.</div>
@elseif ($mailbox->status === 'failed')
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Creation failed: {{ $mailbox->last_error }}. Contact support if this persists.</div>
@endif

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-stat label="Status" :value="ucfirst($mailbox->status)" />
    <x-stat label="Storage" :value="$mailbox->type === 'mailbox' ? $mailbox->used_mb.' MB' : '—'" :hint="$mailbox->type === 'mailbox' && $mailbox->quota_mb ? 'of '.$mailbox->quota_mb.' MB' : null" />
    <x-stat label="Purchase Date" :value="($mailbox->purchased_at ?? $mailbox->created_at)->toFormattedDateString()" />
    <x-stat label="Expiration Date" :value="$mailbox->expires_at?->toFormattedDateString() ?? '—'" />
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    @if ($mailbox->type === 'mailbox')
    <div class="card">
        <div class="card-header"><h2 class="card-title">Sign-in details</h2></div>
        <dl class="divide-y divide-slate-100 text-sm">
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Webmail</dt><dd><a href="{{ route('webmail.login', ['email' => $mailbox->address]) }}" target="_blank" rel="noopener">{{ route('webmail.login') }}</a></dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Username</dt><dd class="font-mono">{{ $mailbox->address }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Last sign-in</dt><dd>{{ $mailbox->last_login_at?->diffForHumans() ?? 'Never' }}</dd></div>
        </dl>
        <form method="POST" action="{{ route('dashboard.mail.password', $mailbox) }}" class="space-y-4 border-t border-slate-100 p-5">
            @csrf
            <p class="font-medium text-slate-900">Change password</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="password" type="password" label="New password" autocomplete="new-password" required />
                <x-field name="password_confirmation" type="password" label="Confirm" autocomplete="new-password" required />
            </div>
            <button class="btn-secondary" @disabled(! in_array($mailbox->status, ['active', 'read_only']))>Change password</button>
        </form>
    </div>
    @endif

    <div class="space-y-6">
        <form method="POST" action="{{ route('dashboard.mail.renew', $mailbox) }}" class="card" x-data="{ years: 1, price: {{ (float) $yearlyPrice }}, balance: {{ (float) $balance }}, get total() { return (this.price * this.years).toFixed(2) } }">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
            <div class="card-header"><h2 class="card-title">Renewal</h2></div>
            <div class="card-body space-y-3 text-sm">
                <div class="flex gap-3"><select name="years" x-model.number="years" class="input flex-1" aria-label="Renew for">@for ($y = 1; $y <= 5; $y++)<option value="{{ $y }}">{{ $y }} {{ \Illuminate\Support\Str::plural('year', $y) }}</option>@endfor</select><button class="btn-primary" :disabled="total > balance" @disabled(in_array($mailbox->status, ['pending', 'failed', 'deleting']))>Renew</button></div>
                <p class="text-slate-500">Total: <span class="font-medium text-slate-900" x-text="total > 0 ? 'BDT ' + total : 'Free'"></span> · Balance BDT {{ $balance }}</p>
                <template x-if="total > balance"><p class="text-amber-700">Not enough balance. <a href="{{ route('dashboard.wallet') }}">Add credit</a>.</p></template>
                @error('balance')<p class="error">{{ $message }}</p>@enderror
            </div>
        </form>
        <form method="POST" action="{{ route('dashboard.mail.auto-renew', $mailbox) }}" class="card card-body flex items-center justify-between gap-4 text-sm">
            @csrf <input type="hidden" name="auto_renew" value="{{ $mailbox->auto_renew ? 0 : 1 }}">
            <span>Auto-renew from balance is <x-badge :status="$mailbox->auto_renew ? 'on' : 'off'">{{ $mailbox->auto_renew ? 'On' : 'Off' }}</x-badge></span>
            <button class="btn-secondary btn-sm">{{ $mailbox->auto_renew ? 'Turn off' : 'Turn on' }}</button>
        </form>
        <form method="POST" action="{{ route('dashboard.mail.destroy', $mailbox) }}" class="card border-rose-200">
            @csrf @method('DELETE')
            <div class="card-header"><h2 class="card-title text-rose-700">Delete account</h2></div>
            <div class="card-body space-y-3">
                <p class="text-sm text-slate-600">All mail in this account is permanently deleted. This cannot be undone and is not refunded.</p>
                <x-field name="confirm_address" label="Type {{ $mailbox->address }} to confirm" autocomplete="off" />
                <button class="btn-danger" @disabled($mailbox->status === 'deleting')>Delete account</button>
            </div>
        </form>
    </div>
</div>
@endsection
