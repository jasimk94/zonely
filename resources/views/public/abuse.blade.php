@extends('layouts.public')
@section('title', 'Report abuse')
@section('content')
<div class="mx-auto max-w-xl px-4 py-16 sm:px-6">
    <h1 class="text-3xl font-semibold tracking-tight text-slate-900">Report abuse</h1>
    <p class="mt-2 text-slate-600">Report spam, phishing, malware or other misuse of a domain or address hosted on our platform.</p>
    <form method="POST" action="{{ route('public.abuse.send') }}" class="card card-body mt-8 space-y-4">
        @csrf
        <div><label class="label">What are you reporting?</label>
            <select name="target_type" class="input" required>@foreach (['subdomain' => 'Hosted domain / website', 'temp_inbox' => 'Temporary address', 'mailbox' => 'Mailbox / sender', 'domain' => 'Domain', 'user' => 'Account'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
        <x-field name="target_value" label="Hostname or email address" placeholder="e.g. shop.example.com" required />
        <div><label class="label">Category</label>
            <select name="category" class="input" required>@foreach (['spam', 'phishing', 'malware', 'illegal', 'other'] as $c)<option value="{{ $c }}">{{ ucfirst($c) }}</option>@endforeach</select></div>
        <div><label class="label" for="description">Details</label><textarea id="description" name="description" rows="5" class="input" required placeholder="Include URLs, headers or timestamps.">{{ old('description') }}</textarea></div>
        <x-field name="email" type="email" label="Your email (optional)" :value="auth()->user()?->email" />
        <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off">
        <button class="btn-primary">Submit report</button>
    </form>
</div>
@endsection
