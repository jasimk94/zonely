@extends('layouts.public')
@section('title', 'Contact')
@section('content')
<div class="mx-auto max-w-xl px-4 py-16 sm:px-6">
    <h1 class="text-3xl font-semibold tracking-tight text-slate-900">Contact & support</h1>
    <p class="mt-2 text-slate-600">Customers can also open a ticket from the dashboard. Email: <a href="mailto:{{ $brand['support_email'] }}">{{ $brand['support_email'] }}</a></p>
    <form method="POST" action="{{ route('public.contact.send') }}" class="card card-body mt-8 space-y-4">
        @csrf
        <x-field name="name" label="Name" :value="auth()->user()?->name" required />
        <x-field name="email" type="email" label="Email" :value="auth()->user()?->email" required />
        <x-field name="subject" label="Subject" required />
        <div><label class="label" for="message">Message</label><textarea id="message" name="message" rows="5" class="input" required>{{ old('message') }}</textarea></div>
        <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off">
        <button class="btn-primary">Send message</button>
    </form>
</div>
@endsection
