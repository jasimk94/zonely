@extends('layouts.public')
@section('title', 'Privacy Policy')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-16 sm:px-6 prose-legal">
    <h1 class="text-3xl font-semibold text-slate-900">Privacy Policy</h1>
    <p class="mt-2 text-sm text-slate-500">Template — have this reviewed by counsel before launch.</p>
    <h2>What we collect</h2><ul><li>Account data: name, email, optional billing details.</li><li>Service data: subdomains, DNS records, mail addresses and their status.</li><li>Temporary mail messages, kept only until the inbox expires or the retention limit is reached.</li><li>Payment records: order, amount, bKash transaction reference. We never receive your bKash PIN.</li><li>Security logs: IP address, device and sign-in times.</li></ul>
    <h2>How we use it</h2><p>To provide and secure the service, process payments, prevent abuse, and meet legal obligations.</p>
    <h2>Processors</h2><p>Cloudflare (DNS), our mail hosting provider, bKash (payments) and our infrastructure providers.</p>
    <h2>Retention</h2><p>Temporary messages are deleted automatically. Invoices and payment records are retained as required by law. Other data is deleted after account deletion is completed.</p>
    <h2>Your rights</h2><p>You can request a copy of your data, correction, or deletion from your account settings or by contacting support.</p>
</div>
@endsection
