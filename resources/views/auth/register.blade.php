@extends('layouts.auth')
@section('title', 'Create account')
@section('content')
<h1 class="text-xl font-semibold text-slate-900">Create your account</h1>
<p class="mt-1 text-sm text-slate-500">Start free. Upgrade any time.</p>
<form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
    @csrf
    <x-field name="name" label="Full name" required autocomplete="name" />
    <x-field name="email" type="email" label="Email" required autocomplete="email" />
    <x-field name="password" type="password" label="Password" required autocomplete="new-password" hint="At least 8 characters." />
    <x-field name="password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />
    <label class="flex items-start gap-2 text-sm text-slate-600">
        <input type="checkbox" name="terms" value="1" class="checkbox mt-0.5" required>
        <span>I agree to the <a href="{{ route('public.legal', 'terms') }}" target="_blank">Terms</a>, <a href="{{ route('public.legal', 'privacy') }}" target="_blank">Privacy Policy</a> and <a href="{{ route('public.legal', 'acceptable-use') }}" target="_blank">Acceptable Use Policy</a>.</span>
    </label>
    @error('terms')<p class="error">{{ $message }}</p>@enderror
    <button class="btn-primary w-full">Create account</button>
</form>
<p class="mt-6 text-center text-sm text-slate-500">Already registered? <a href="{{ route('login') }}">Log in</a></p>
@endsection
