@extends('layouts.app')
@section('title', 'Profile')
@section('content')
<x-page-header title="Profile" eyebrow="Account" />
@if (session('status') === 'profile-information-updated')<div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">Profile saved.</div>@endif
<form method="POST" action="{{ route('user-profile-information.update') }}" class="card max-w-2xl">
    @csrf @method('PUT')
    <div class="card-header"><h2 class="card-title">Personal & billing details</h2></div>
    <div class="grid gap-4 p-6 sm:grid-cols-2">
        @foreach (['name' => 'Full name', 'email' => 'Email', 'phone' => 'Phone', 'company' => 'Company'] as $f => $l)
            <div><label class="label" for="{{ $f }}">{{ $l }}</label><input id="{{ $f }}" name="{{ $f }}" type="{{ $f === 'email' ? 'email' : 'text' }}" class="input" value="{{ old($f, $user->$f) }}" @if (in_array($f, ['name', 'email'])) required @endif>
            @error($f, 'updateProfileInformation')<p class="error">{{ $message }}</p>@enderror</div>
        @endforeach
        <div class="sm:col-span-2"><label class="label" for="billing_address">Billing address</label><textarea id="billing_address" name="billing_address" rows="3" class="input">{{ old('billing_address', $user->billing_address) }}</textarea>@error('billing_address', 'updateProfileInformation')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="country">Country code</label><input id="country" name="country" maxlength="2" class="input uppercase" value="{{ old('country', $user->country) }}" placeholder="BD">@error('country', 'updateProfileInformation')<p class="error">{{ $message }}</p>@enderror</div>
    </div>
    <p class="px-6 text-xs text-slate-500">Changing your email requires verifying the new address. Billing details appear on future invoices; issued invoices are not changed.</p>
    <div class="mt-4 flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Save profile</button></div>
</form>

<div class="card mt-8 max-w-2xl border-rose-200" x-data="{ open: false }">
    <div class="card-header"><h2 class="card-title text-rose-700">Delete account</h2><button type="button" @click="open = !open" class="btn-secondary btn-sm">Request deletion</button></div>
    <form x-show="open" x-cloak method="POST" action="{{ route('dashboard.account.delete') }}" class="space-y-4 p-6">
        @csrf
        <p class="text-sm text-slate-600">We'll remove your subdomains, mailboxes and inboxes and close your account. Invoices are kept as required by law. This cannot be undone.</p>
        <x-field name="password" label="Confirm with your password" type="password" required autocomplete="current-password" />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="checkbox" required> I understand this is permanent</label>
        <button class="btn-danger">Delete my account</button>
    </form>
</div>
@endsection
