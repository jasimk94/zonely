@extends('layouts.public')
@section('title', 'API reference')
@section('content')
@php
$groups = [
    'Authentication' => [['POST', '/auth/register', 'Create an account'], ['POST', '/auth/token', 'Exchange email + password (+ 2FA code) for a token'], ['DELETE', '/auth/token', 'Revoke the current token']],
    'Account' => [['GET', '/me', 'Current user'], ['GET', '/overview', 'Plan, usage and limits'], ['GET', '/notifications', 'Notifications']],
    'Subdomain' => [['GET', '/subdomain/domains', 'Parent domains with Subdomain service ON for you'], ['GET', '/subdomains', 'List subdomains'], ['POST', '/subdomains', 'Create (supports Idempotency-Key header)'], ['GET', '/subdomains/{id}', 'Get one'], ['PATCH', '/subdomains/{id}', 'Change target'], ['DELETE', '/subdomains/{id}', 'Delete with its DNS records'], ['POST', '/subdomains/{id}/retry', 'Retry failed provisioning']],
    'Mail' => [['GET', '/mail/domains', 'Domains with Mail service ON, with available products'], ['GET|POST', '/mail/temp-inboxes', 'List / create temporary inboxes'], ['GET|DELETE', '/mail/temp-inboxes/{id}', 'Get / delete an inbox'], ['GET', '/mail/temp-inboxes/{id}/messages', 'List messages'], ['GET', '/mail/temp-inboxes/{id}/messages/{messageId}', 'Read a message'], ['GET|POST', '/mail/mailboxes', 'List / create mailboxes and forwarding'], ['GET|DELETE', '/mail/mailboxes/{id}', 'Get / delete a mailbox'], ['POST', '/mail/mailboxes/{id}/password', 'New password (returned once)']],
    'Billing' => [['GET', '/plans', 'Public plans'], ['GET', '/subscription', 'Current subscription'], ['POST', '/checkout/quote', 'Server-side price quote'], ['POST', '/checkout/orders', 'Create order'], ['POST', '/checkout/orders/{reference}/pay', 'Start bKash payment (returns redirect_url)'], ['GET', '/orders/{reference}', 'Order status'], ['GET', '/invoices', 'List invoices'], ['GET', '/invoices/{id}', 'Get an invoice'], ['GET', '/invoices/{id}/pdf', 'Invoice PDF']],
    'Support' => [['GET|POST', '/tickets', 'List / open tickets'], ['GET', '/tickets/{id}', 'Ticket with messages'], ['POST', '/tickets/{id}/reply', 'Reply']],
];
@endphp
<div class="mx-auto max-w-4xl px-4 py-16 sm:px-6">
    <h1 class="text-3xl font-semibold tracking-tight text-slate-900">API reference</h1>
    <p class="mt-3 text-slate-600">Base URL <code class="kbd">{{ url('/api/v1') }}</code>. Authenticate with <code class="kbd">Authorization: Bearer &lt;token&gt;</code>. API access depends on your plan.</p>
    <div class="mt-4 flex flex-wrap gap-2"><a href="{{ asset('docs/openapi.yaml') }}" class="btn-primary btn-sm">Download OpenAPI 3.1 spec</a>@auth<a href="{{ route('dashboard.account.tokens') }}" class="btn-secondary btn-sm">Manage tokens</a>@endauth</div>

    <div class="card card-body mt-8 text-sm">
        <h2 class="font-semibold text-slate-900">Response format</h2>
        <pre class="mt-3 overflow-x-auto rounded-lg bg-slate-900 p-4 text-xs text-slate-100">{ "success": true,  "data": { ... }, "meta": { "current_page": 1, "total": 3 } }
{ "success": false, "error": { "code": "limit_reached", "message": "You have reached your plan limit for subdomains." } }</pre>
        <p class="mt-3 text-slate-600">Rate limit: 60 requests/minute per token. DNS changes and checkout are limited further. Domains appear in Subdomain or Mail lists only where that service is switched on.</p>
    </div>

    @foreach ($groups as $group => $rows)
        <div class="card mt-6">
            <div class="card-header"><h2 class="card-title">{{ $group }}</h2></div>
            <ul class="divide-y divide-slate-100">
                @foreach ($rows as [$method, $path, $desc])
                    <li class="flex flex-col gap-1 px-5 py-3 sm:flex-row sm:items-center sm:gap-4"><span class="w-24 shrink-0 font-mono text-xs font-semibold text-brand">{{ $method }}</span><span class="font-mono text-sm text-slate-900">{{ $path }}</span><span class="text-sm text-slate-500 sm:ml-auto">{{ $desc }}</span></li>
                @endforeach
            </ul>
        </div>
    @endforeach

    <div class="card card-body mt-6 text-sm">
        <h2 class="font-semibold text-slate-900">Example: create a subdomain</h2>
        <pre class="mt-3 overflow-x-auto rounded-lg bg-slate-900 p-4 text-xs text-slate-100">curl -X POST {{ url('/api/v1/subdomains') }} \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -H "Idempotency-Key: 6f1c…" \
  -d domain_id=01J… -d label=myproject</pre>
    </div>
</div>
@endsection
