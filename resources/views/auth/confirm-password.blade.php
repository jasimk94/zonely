@extends('layouts.auth')
@section('title', 'Confirm password')
@section('content')
<h1 class="text-xl font-semibold text-slate-900">Confirm your password</h1>
<p class="mt-1 text-sm text-slate-500">This is a secure area. Please confirm your password to continue.</p>
<form method="POST" action="{{ route('password.confirm') }}" class="mt-6 space-y-4">
    @csrf
    <x-field name="password" type="password" label="Password" required autocomplete="current-password" autofocus />
    <button class="btn-primary w-full">Confirm</button>
</form>
@endsection
