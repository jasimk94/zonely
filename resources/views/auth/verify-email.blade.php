@extends('layouts.auth')
@section('title', 'Verify your email')
@section('content')
<h1 class="text-xl font-semibold text-slate-900">Verify your email</h1>
<p class="mt-2 text-sm text-slate-600">We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Click it to activate your account.</p>
@if (session('status') === 'verification-link-sent')<div class="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">A new verification link has been sent.</div>@endif
<div class="mt-6 flex items-center justify-between gap-3">
    <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="btn-primary">Resend link</button></form>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-ghost">Log out</button></form>
</div>
@endsection
