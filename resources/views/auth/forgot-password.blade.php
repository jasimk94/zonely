@extends('layouts.auth')
@section('title', 'Reset password')
@section('content')
<h1 class="text-xl font-semibold text-slate-900">Reset your password</h1>
<p class="mt-1 text-sm text-slate-500">We'll email you a reset link.</p>
@if (session('status'))<div class="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>@endif
<form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
    @csrf
    <x-field name="email" type="email" label="Email" required autofocus />
    <button class="btn-primary w-full">Send reset link</button>
</form>
<p class="mt-6 text-center text-sm"><a href="{{ route('login') }}">Back to log in</a></p>
@endsection
