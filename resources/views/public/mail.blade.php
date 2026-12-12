@extends('layouts.public')
@section('title', 'Email')
@section('content')
<div class="mx-auto max-w-5xl px-4 py-16 sm:px-6">
    <p class="text-sm font-semibold text-brand">Mail Management</p>
    <h1 class="mt-2 text-4xl font-semibold tracking-tight text-slate-900">Email that fits the job.</h1>
    <p class="mt-4 max-w-2xl text-lg text-slate-600">Two distinct mail products, offered only on domains where our team has enabled the Mail service.</p>
    <div class="mt-12 grid gap-6 md:grid-cols-2">
        <div class="card p-6">
            <h2 class="text-lg font-semibold text-slate-900">Temporary inboxes</h2>
            <p class="mt-2 text-sm text-slate-600">Receive-only addresses that expire automatically. Ideal for testing and keeping your main inbox clean.</p>
            <ul class="mt-4 space-y-1.5 text-sm text-slate-600"><li>• Random or chosen address</li><li>• Configurable lifetime</li><li>• Auto-deleted messages</li><li>• Attachments disabled for safety</li></ul>
            <a href="{{ route('temp-mail') }}" class="btn-secondary mt-6">Open temporary mail</a>
        </div>
        <div class="card p-6">
            <h2 class="text-lg font-semibold text-slate-900">Custom-domain mailboxes</h2>
            <p class="mt-2 text-sm text-slate-600">Real, persistent mailboxes provided by a dedicated mail host, with IMAP/SMTP access and storage quotas.</p>
            <ul class="mt-4 space-y-1.5 text-sm text-slate-600"><li>• IMAP, SMTP and webmail details</li><li>• MX, SPF, DKIM and DMARC status</li><li>• Password reset and quotas</li><li>• Optional aliases / forwarding</li></ul>
            <a href="{{ route('public.custom-email') }}" class="btn-secondary mt-6">Learn more</a>
        </div>
    </div>
    <p class="mt-10 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">Some websites block disposable addresses. Temporary mail must not be used to evade identity checks or anti-abuse controls — see our <a href="{{ route('public.legal', 'acceptable-use') }}">Acceptable Use Policy</a>.</p>
</div>
@endsection
