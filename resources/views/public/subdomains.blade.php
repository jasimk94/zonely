@extends('layouts.public')
@section('title', 'Subdomains')
@section('content')
<div class="mx-auto max-w-5xl px-4 py-16 sm:px-6">
    <p class="text-sm font-semibold text-brand">Subdomain Management</p>
    <h1 class="mt-2 text-4xl font-semibold tracking-tight text-slate-900">Your name on a domain people recognise.</h1>
    <p class="mt-4 max-w-2xl text-lg text-slate-600">Choose from parent domains our team has enabled for subdomains, pick a label, and we create the DNS record in Cloudflare for you.</p>
    <div class="mt-12 grid gap-6 md:grid-cols-3">
        @foreach ([['1. Pick a parent domain', 'Only domains with the Subdomain service switched on are listed — and only those your plan can use.'], ['2. Choose your label', 'We validate syntax, reserved names and availability instantly. Internationalised names are converted safely.'], ['3. We provision DNS', 'A queued job creates the record through the Cloudflare API, then checks propagation. You see Active, Pending or Failed with guidance.']] as [$t, $d])
            <div class="card card-body"><h3 class="font-semibold text-slate-900">{{ $t }}</h3><p class="mt-2 text-sm text-slate-600">{{ $d }}</p></div>
        @endforeach
    </div>
    <div class="mt-12 card card-body">
        <h2 class="text-lg font-semibold text-slate-900">What you get</h2>
        <ul class="mt-4 grid gap-3 text-sm text-slate-600 sm:grid-cols-2">
            <li>✓ Automatic routing to the platform's default target</li><li>✓ Optional custom A, AAAA or CNAME target (plan dependent)</li>
            <li>✓ DNS status and propagation checks with retry</li><li>✓ Extra records under your subdomain (plan dependent)</li>
            <li>✓ Search, filter and activity history</li><li>✓ REST API for automation</li>
        </ul>
    </div>
    <div class="mt-10 flex gap-3"><a href="{{ route('register') }}" class="btn-primary">Claim a subdomain</a><a href="{{ route('public.pricing') }}" class="btn-secondary">See plans</a></div>
</div>
@endsection
