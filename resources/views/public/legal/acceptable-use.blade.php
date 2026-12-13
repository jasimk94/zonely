@extends('layouts.public')
@section('title', 'Acceptable Use Policy')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-16 sm:px-6 prose-legal">
    <h1 class="text-3xl font-semibold text-slate-900">Acceptable Use Policy</h1>
    <p>You may not use {{ $brand['name'] }} to:</p>
    <ul>
        <li>Send or facilitate spam, phishing, malware distribution or fraud.</li>
        <li>Impersonate others or host deceptive content on your domains.</li>
        <li>Bypass third-party identity verification, rate limits, bans or anti-abuse controls using temporary addresses.</li>
        <li>Create accounts in bulk or automate inbox creation beyond published limits.</li>
        <li>Point DNS records at private, internal or otherwise prohibited targets.</li>
        <li>Store or distribute illegal content.</li>
    </ul>
    <h2>Enforcement</h2><p>We may rate-limit, suspend or remove resources and accounts that breach this policy, and cooperate with lawful requests. Report abuse at <a href="{{ route('public.abuse') }}">{{ route('public.abuse') }}</a>.</p>
</div>
@endsection
