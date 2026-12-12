@extends('layouts.auth')
@section('title', 'Two-factor authentication')
@section('content')
<div x-data="{ recovery: false }">
    <h1 class="text-xl font-semibold text-slate-900">Two-factor authentication</h1>
    <p class="mt-1 text-sm text-slate-500" x-show="!recovery">Enter the 6-digit code from your authenticator app.</p>
    <p class="mt-1 text-sm text-slate-500" x-show="recovery" x-cloak>Enter one of your emergency recovery codes.</p>
    <form method="POST" action="{{ route('two-factor.login') }}" class="mt-6 space-y-4">
        @csrf
        <div x-show="!recovery"><x-field name="code" label="Code" inputmode="numeric" autocomplete="one-time-code" autofocus /></div>
        <div x-show="recovery" x-cloak><x-field name="recovery_code" label="Recovery code" autocomplete="one-time-code" /></div>
        <button class="btn-primary w-full">Continue</button>
    </form>
    <button type="button" class="mt-4 w-full text-center text-sm text-brand" @click="recovery = !recovery" x-text="recovery ? 'Use an authentication code' : 'Use a recovery code'"></button>
</div>
@endsection
