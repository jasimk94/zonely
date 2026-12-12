@extends('layouts.auth')
@section('title', 'Choose a new password')
@section('content')
<h1 class="text-xl font-semibold text-slate-900">Choose a new password</h1>
<form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
    @csrf
    <input type="hidden" name="token" value="{{ $request->route('token') }}">
    <x-field name="email" type="email" label="Email" :value="$request->email" required />
    <x-field name="password" type="password" label="New password" required autocomplete="new-password" />
    <x-field name="password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />
    <button class="btn-primary w-full">Reset password</button>
</form>
@endsection
