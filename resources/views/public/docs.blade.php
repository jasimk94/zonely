@extends('layouts.public')
@section('title', 'How it works')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-16 sm:px-6 prose-legal">
    <h1 class="text-4xl font-semibold tracking-tight text-slate-900">How it works</h1>
    <h2>Two separate products</h2>
    <p>Subdomain Management and Mail Management have separate menus, quotas, and statuses. A parent domain may offer one, both, or neither — our administrators switch each service on independently per domain.</p>
    <h2>Creating a subdomain</h2>
    <ul><li>Open <strong>Subdomain → Create subdomain</strong> and choose a parent domain.</li><li>Enter a label (letters, numbers, hyphens; 1–63 characters).</li><li>We create the DNS record through Cloudflare and verify that it resolves. Propagation typically takes a few minutes.</li></ul>
    <h2>Creating mail</h2>
    <ul><li>Open <strong>Mail</strong> and choose a mail domain.</li><li>Pick <em>temporary inbox</em> (receive-only, expires) or <em>mailbox</em> (persistent, hosted by our mail provider).</li><li>Mailbox passwords are shown once; we never store them.</li></ul>
    <h2>Cloudflare and nameservers</h2>
    <p>Cloudflare is our DNS control layer. Nameservers are set at your domain registrar, not by creating DNS records. When you connect your own domain we show the nameservers Cloudflare requires and step-by-step instructions.</p>
    <h2>Payments</h2>
    <p>Checkout uses the official bKash payment flow. A payment is only treated as successful after our servers confirm it directly with bKash.</p>
    <h2>API</h2>
    <p>Everything in the dashboard is also available through a versioned REST API at <span class="kbd">/api/v1</span>. See the <a href="{{ url('/docs/api') }}">API reference</a>.</p>
</div>
@endsection
