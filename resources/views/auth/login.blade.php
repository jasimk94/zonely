@extends('layouts.auth')
@section('title', 'Log in')
@section('content')
<h1 class="text-xl font-semibold text-slate-900">Welcome back</h1>
<p class="mt-1 text-sm text-slate-500">Log in to manage your subdomains and mail.</p>
<form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
    @csrf
    <x-field name="email" type="email" label="Email" required autofocus autocomplete="email" />
    <div>
        <div class="flex items-center justify-between"><label for="password" class="label">Password</label><a href="{{ route('password.request') }}" class="mb-1.5 text-xs">Forgot password?</a></div>
        <input id="password" name="password" type="password" class="input" required autocomplete="current-password">
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remember" class="checkbox"> Remember me</label>
    <button class="btn-primary w-full">Log in</button>
</form>
<p class="mt-6 text-center text-sm text-slate-500">New here? <a href="{{ route('register') }}">Create an account</a></p>
@endsection
