@extends('layouts.app')
@section('title', $mailbox->address)
@section('content')
<x-page-header :title="$mailbox->address" :eyebrow="$mailbox->type === 'forwarding' ? 'Forwarding address' : 'Mailbox'" />

@if (session('one_time_password'))
    <div class="mb-6 rounded-lg border border-emerald-300 bg-emerald-50 p-4">
        <p class="text-sm font-medium text-emerald-900">Mailbox password — shown only once</p>
        <div class="mt-2 flex flex-wrap items-center gap-2"><code class="rounded bg-white px-3 py-1.5 font-mono text-sm ring-1 ring-emerald-200">{{ session('one_time_password') }}</code><button type="button" class="btn-secondary btn-sm" data-copy="{{ session('one_time_password') }}">Copy</button></div>
        <p class="mt-2 text-xs text-emerald-800">Store it in your password manager now. We don't keep a readable copy.</p>
    </div>
@endif
@if ($mailbox->last_error && $mailbox->status !== 'active')<div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $mailbox->last_error }}</div>@endif
@unless ($mailbox->mailDomain->domain->mailEnabled())<div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Mail service on this domain is currently turned off by the platform. Changes may be restricted.</div>@endunless

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Details</h2><x-badge :status="$mailbox->status" /></div>
            <dl class="grid gap-4 p-6 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Address</dt><dd class="font-mono">{{ $mailbox->address }}</dd></div>
                @if ($mailbox->type === 'forwarding')
                    <div><dt class="text-slate-500">Forwards to</dt><dd class="font-mono">{{ $mailbox->forward_to }}</dd></div>
                @else
                    <div><dt class="text-slate-500">Storage</dt><dd>{{ $mailbox->used_mb }} / {{ $mailbox->quota_mb }} MB <span class="text-xs text-slate-500">({{ $mailbox->usage_synced_at ? 'synced '.$mailbox->usage_synced_at->diffForHumans() : 'not synced' }})</span></dd>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand" style="width: {{ $mailbox->usagePercent() }}%"></div></div></div>
                @endif
                <div><dt class="text-slate-500">Created</dt><dd>{{ $mailbox->created_at->toDayDateTimeString() }}</dd></div>
            </dl>
        </div>
        @if ($mailbox->type === 'mailbox')
        <div class="card">
            <div class="card-header"><h2 class="card-title">Connection settings</h2></div>
            @if (count($connection) > 1)
                <dl class="divide-y divide-slate-100 text-sm">
                    @foreach ($connection as $k => $v)
                        <div class="flex justify-between gap-4 px-6 py-3"><dt class="text-slate-500">{{ ['username' => 'Username', 'imap_host' => 'IMAP server', 'imap_port' => 'IMAP port', 'imap_security' => 'IMAP security', 'pop_host' => 'POP3 server', 'pop_port' => 'POP3 port', 'smtp_host' => 'SMTP server', 'smtp_port' => 'SMTP port', 'smtp_security' => 'SMTP security', 'webmail_url' => 'Webmail'][$k] ?? $k }}</dt><dd class="font-mono">@if ($k === 'webmail_url')<a href="{{ $v }}" target="_blank" rel="noopener">{{ $v }}</a>@else{{ $v }}@endif</dd></div>
                    @endforeach
                </dl>
            @else
                <p class="px-6 py-5 text-sm text-slate-500">The mail provider hasn't published connection settings yet. Contact support for IMAP/SMTP details.</p>
            @endif
        </div>
        @endif
    </div>
    <div class="card card-body space-y-3 self-start">
        <h2 class="card-title">Actions</h2>
        @if ($mailbox->type === 'mailbox' && $mailbox->status === 'active')
            <form method="POST" action="{{ route('dashboard.mail.mailboxes.password', $mailbox) }}" data-confirm="Generate a new password? The old one stops working.">@csrf<button class="btn-secondary w-full">Reset password</button></form>
            <form method="POST" action="{{ route('dashboard.mail.mailboxes.sync', $mailbox) }}">@csrf<button class="btn-secondary w-full">Refresh usage</button></form>
        @endif
        @if ($mailbox->status === 'active')
            <form method="POST" action="{{ route('dashboard.mail.mailboxes.suspend', $mailbox) }}" data-confirm="Suspend this mailbox?">@csrf<button class="btn-secondary w-full">Suspend</button></form>
        @elseif ($mailbox->status === 'suspended')
            <form method="POST" action="{{ route('dashboard.mail.mailboxes.resume', $mailbox) }}">@csrf<button class="btn-secondary w-full">Resume</button></form>
        @endif
        <form method="POST" action="{{ route('dashboard.mail.mailboxes.destroy', $mailbox) }}" data-confirm="Delete {{ $mailbox->address }}? Mail stored in it will be removed by the provider.">@csrf @method('DELETE')<button class="btn-danger w-full">Delete</button></form>
    </div>
</div>
@endsection
