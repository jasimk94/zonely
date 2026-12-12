@extends('layouts.public')
@section('title', 'FAQ')
@section('content')
@php $faqs = [
    ['Why can I see a domain in Subdomains but not in Mail?', 'Each domain has independent service switches. A domain enabled for subdomains is not automatically enabled for mail, and vice versa.'],
    ['How long does a new subdomain take?', 'The DNS record is usually created within seconds. Public resolution can take a few minutes depending on caches.'],
    ['Will every website accept a temporary address?', 'No. Some services block disposable addresses. We do not promise universal acceptance.'],
    ['Can temporary inboxes send email?', 'No. Temporary inboxes are receive-only and attachments are disabled.'],
    ['What happens if my payment fails?', 'Your subscription enters a past-due and then a grace period. Existing subdomains and mailboxes are kept; creating new ones may be paused until you renew.'],
    ['Do you store my mailbox password?', 'No. It is passed to the mail provider and shown to you once.'],
    ['Can I use my own domain?', 'Yes, on plans that include custom domains. Verify ownership with a TXT record; DNS can be automated through your own Cloudflare account or managed manually.'],
    ['Do you register domains?', 'Not yet. Domain registration and registrar-level nameserver changes need a registrar integration, which is planned separately.'],
]; @endphp
<div class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
    <h1 class="text-4xl font-semibold tracking-tight text-slate-900">Frequently asked questions</h1>
    <div class="mt-10 divide-y divide-slate-200 border-y border-slate-200">
        @foreach ($faqs as [$q, $a])
            <details class="group py-5"><summary class="flex cursor-pointer list-none items-center justify-between font-medium text-slate-900">{{ $q }}<span class="ml-4 text-slate-400 group-open:rotate-45">+</span></summary><p class="mt-3 text-sm text-slate-600">{{ $a }}</p></details>
        @endforeach
    </div>
</div>
@endsection
