@extends('layouts.app')
@section('title', 'Password & 2FA')
@section('content')
<x-page-header title="Password & two-factor authentication" eyebrow="Account" />
@php $status = session('status'); @endphp
@if ($status)
    <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ ['password-updated' => 'Password changed.', 'two-factor-authentication-enabled' => 'Scan the QR code and enter a code to finish enabling 2FA.', 'two-factor-authentication-confirmed' => 'Two-factor authentication is on.', 'two-factor-authentication-disabled' => 'Two-factor authentication is off.', 'recovery-codes-generated' => 'New recovery codes generated.'][$status] ?? $status }}</div>
@endif

<div class="grid max-w-3xl gap-6">
    <form method="POST" action="{{ route('user-password.update') }}" class="card">
        @csrf @method('PUT')
        <div class="card-header"><h2 class="card-title">Change password</h2></div>
        <div class="grid gap-4 p-6 sm:grid-cols-3">
            @foreach (['current_password' => 'Current password', 'password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $f => $l)
                <div><label class="label" for="{{ $f }}">{{ $l }}</label><input id="{{ $f }}" name="{{ $f }}" type="password" class="input" required autocomplete="{{ $f === 'current_password' ? 'current-password' : 'new-password' }}">@error($f, 'updatePassword')<p class="error">{{ $message }}</p>@enderror</div>
            @endforeach
        </div>
        <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Update password</button></div>
    </form>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Two-factor authentication</h2><x-badge :status="$user->two_factor_confirmed_at ? 'on' : 'off'">{{ $user->two_factor_confirmed_at ? 'Enabled' : 'Disabled' }}</x-badge></div>
        <div class="space-y-4 p-6 text-sm">
            @if (! $user->two_factor_secret)
                <p class="text-slate-600">Add a second step at sign-in using an authenticator app.</p>
                <form method="POST" action="{{ route('two-factor.enable') }}">@csrf<button class="btn-primary">Enable 2FA</button></form>
            @elseif (! $user->two_factor_confirmed_at)
                <p class="text-slate-600">Scan this QR code with your authenticator app, then enter the 6-digit code.</p>
                <div class="inline-block rounded-lg bg-white p-3 ring-1 ring-slate-200">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <p class="text-xs text-slate-500">Setup key: <span class="font-mono">{{ decrypt($user->two_factor_secret) }}</span></p>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="flex max-w-sm gap-2">@csrf<input name="code" inputmode="numeric" autocomplete="one-time-code" class="input" placeholder="123456" required><button class="btn-primary">Confirm</button></form>
                @error('code', 'confirmTwoFactorAuthentication')<p class="error">{{ $message }}</p>@enderror
            @else
                <p class="text-slate-600">Store these recovery codes somewhere safe. Each can be used once if you lose your device.</p>
                <div class="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-4 font-mono text-xs sm:grid-cols-4">@foreach ($user->recoveryCodes() as $code)<span>{{ $code }}</span>@endforeach</div>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">@csrf<button class="btn-secondary">Regenerate codes</button></form>
                    <form method="POST" action="{{ route('two-factor.disable') }}" data-confirm="Turn off two-factor authentication?">@csrf @method('DELETE')<button class="btn-ghost text-rose-600">Disable 2FA</button></form>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
