@extends('layouts.public')
@section('title', 'Terms of Service')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-16 sm:px-6 prose-legal">
    <h1 class="text-3xl font-semibold text-slate-900">Terms of Service</h1>
    <p class="mt-2 text-sm text-slate-500">Template — have this reviewed by counsel before launch.</p>
    <h2>1. The service</h2><p>{{ $brand['name'] }} provides subdomains on platform-managed parent domains, temporary receive-only inboxes, and mailboxes hosted by third-party mail providers. Service availability on any domain is controlled by the platform.</p>
    <h2>2. Accounts</h2><p>You must provide accurate information, keep credentials secure and are responsible for activity on your account. We may suspend accounts that breach these terms or the Acceptable Use Policy.</p>
    <h2>3. Plans and payment</h2><p>Paid plans are billed monthly or yearly via bKash. Services are activated only after the payment is verified with the payment provider. Failed renewals lead to a past-due period, a grace period and then suspension of new resource creation; existing resources are not silently deleted.</p>
    <h2>4. Your content</h2><p>You are responsible for content served from your subdomains and sent to or from your mailboxes.</p>
    <h2>5. Availability</h2><p>DNS propagation, third-party mail acceptance and upstream providers are outside our full control. Some websites reject disposable addresses.</p>
    <h2>6. Termination</h2><p>You may cancel at any time. We may terminate for breach after notice, except where immediate action is required to prevent harm.</p>
    <h2>7. Liability</h2><p>To the maximum extent permitted by law, our liability is limited to the fees you paid in the 12 months preceding the claim.</p>
</div>
@endsection
