@extends('layouts.public')
@section('title', 'Custom-domain email')
@section('content')
<div class="mx-auto max-w-4xl px-4 py-16 sm:px-6">
    <h1 class="text-4xl font-semibold tracking-tight text-slate-900">Professional email on your own domain</h1>
    <p class="mt-4 text-lg text-slate-600">Use <span class="font-mono">hello@your-company.com</span> with a real mailbox. Connect your domain, verify ownership with a TXT record, and we publish the exact records your mail provider requires.</p>
    <div class="mt-10 space-y-4">
        @foreach ([['Connect your domain', 'Add it in your dashboard and verify ownership with a DNS TXT record. If your DNS is on Cloudflare, connect a scoped API token so we can publish records automatically — or add them yourself in manual mode.'], ['Mail DNS, not guesswork', 'MX, SPF, DKIM and DMARC values come from the mail provider, never invented. We track their status so you can fix issues quickly.'], ['DNS ≠ mailbox', 'Publishing DNS records does not create a mailbox. Mailboxes are provisioned separately with the mail host, and you see each step’s status.']] as [$t, $d])
            <div class="card card-body"><h3 class="font-semibold text-slate-900">{{ $t }}</h3><p class="mt-1 text-sm text-slate-600">{{ $d }}</p></div>
        @endforeach
    </div>
    <a href="{{ route('register') }}" class="btn-primary mt-10">Get started</a>
</div>
@endsection
