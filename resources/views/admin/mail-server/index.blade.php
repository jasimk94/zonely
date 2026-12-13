@extends('layouts.admin')
@section('title', 'Mail server')
@section('content')
<x-page-header title="Mail server" eyebrow="Mail" subtitle="All email accounts live on this built-in mail server and are read in the built-in webmail. Turn on Mail for a domain and the Cloudflare part is set up automatically." />

@php
    $active = $mailDomains->where('routing_status', 'active')->count();
    $failed = $mailDomains->where('routing_status', 'failed')->count();
@endphp
<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-stat label="Mail domains" :value="$mailDomains->count()" :hint="$active.' receiving mail'.($failed ? ', '.$failed.' need attention' : '')" />
    <x-stat label="Incoming mail" value="Cloudflare Email Routing" :hint="$cloudflareFake ? 'Test mode: no Cloudflare calls are made.' : 'Worker: '.$workerName" />
    <x-stat label="Outgoing mail" :value="$smtpReady ? 'SMTP server' : 'Not set up'" :hint="$smtpReady ? 'Webmail sends through Admin → SMTP server.' : 'Set up Admin → SMTP server so accounts can send to outside addresses.'" />
</div>

@unless ($smtpReady)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Accounts can receive mail, but sending to outside addresses needs an SMTP server. <a href="{{ route('admin.smtp') }}" class="font-medium underline">Set up SMTP</a>.</div>
@endunless

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Domains with mail</h2>
                @if ($mailDomains->isNotEmpty())
                    <form method="POST" action="{{ route('admin.mail-server.setup') }}">@csrf<button class="btn-secondary btn-sm">Run setup for all</button></form>
                @endif
            </div>
            <div class="table-wrap"><table class="table" data-stack>
                <thead><tr><th>Domain</th><th>Cloudflare</th><th>Accounts</th><th>Last check</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($mailDomains as $md)
                    <tr>
                        <td data-label="Domain"><a href="{{ route('admin.domains.show', $md->domain_id) }}" class="font-medium text-brand hover:underline">{{ $md->domain?->name }}</a></td>
                        <td data-label="Cloudflare">
                            <x-badge :status="$md->routing_status === 'none' ? 'pending' : $md->routing_status">{{ ['active' => 'Receiving', 'pending' => 'Setting up', 'failed' => 'Failed', 'none' => 'Not set up'][$md->routing_status] ?? $md->routing_status }}</x-badge>
                            @if ($md->routing_error)<p class="mt-1 max-w-xs text-xs text-rose-700">{{ $md->routing_error }}</p>@endif
                        </td>
                        <td data-label="Accounts">{{ $md->mailboxes_count }}</td>
                        <td data-label="Last check" class="text-xs text-slate-500">{{ $md->routing_checked_at?->diffForHumans() ?? '—' }}</td>
                        <td class="text-right"><form method="POST" action="{{ route('admin.mail-server.setup') }}">@csrf<input type="hidden" name="mail_domain_id" value="{{ $md->id }}"><button class="btn-ghost btn-sm">Run setup again</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty title="No domains with mail yet" text="Open a domain under Domains and turn on its Mail switch." /></td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>

        <form method="POST" action="{{ route('admin.mail-server.update') }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">Settings</h2></div>
            <div class="card-body space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="storage_mb">Storage per email account (MB)</label>
                        <input id="storage_mb" name="storage_mb" type="number" min="50" max="102400" value="{{ old('storage_mb', $storageMb) }}" class="input" required>
                        <p class="mt-1 text-xs text-slate-500">Applies to new accounts.</p>
                    </div>
                    <div>
                        <label class="label" for="worker_name">Cloudflare Worker name</label>
                        <input id="worker_name" name="worker_name" value="{{ old('worker_name', $workerName) }}" class="input font-mono" pattern="[a-z0-9][a-z0-9-]*" maxlength="63">
                        <p class="mt-1 text-xs text-slate-500">Lowercase letters, digits and dashes.</p>
                    </div>
                </div>
                <div>
                    <h3 class="text-sm font-semibold">Extra DNS records for sending (optional)</h3>
                    <p class="mb-3 text-xs text-slate-500">Cloudflare Email Routing adds its own MX and SPF records. If your SMTP provider gives you DKIM, DMARC or verification records, enter them here exactly as given; they are added to every mail domain. Use <span class="font-mono">{domain}</span> where the domain name goes.</p>
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th>Purpose</th><th>Type</th><th>Name</th><th>Value</th></tr></thead>
                        <tbody>
                        @foreach ($records as $i => $r)
                            <tr>
                                <td><select name="records[{{ $i }}][purpose]" class="input min-w-32" aria-label="Purpose">@foreach (['mail_dkim' => 'DKIM', 'mail_dmarc' => 'DMARC', 'mail_spf' => 'SPF', 'mail_verification' => 'Verification', 'mail_other' => 'Other'] as $p => $l)<option value="{{ $p }}" @selected(($r['purpose'] ?? 'mail_dkim') === $p)>{{ $l }}</option>@endforeach</select></td>
                                <td><select name="records[{{ $i }}][type]" class="input min-w-24" aria-label="Type"><option value="">—</option>@foreach (['TXT', 'CNAME'] as $t)<option @selected(($r['type'] ?? '') === $t)>{{ $t }}</option>@endforeach</select></td>
                                <td><input name="records[{{ $i }}][name]" value="{{ $r['name'] ?? '' }}" class="input min-w-36 font-mono text-xs" placeholder="@" aria-label="Name"></td>
                                <td><input name="records[{{ $i }}][content]" value="{{ $r['content'] ?? '' }}" class="input min-w-72 font-mono text-xs" aria-label="Value"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    <p class="mt-2 text-xs text-slate-500">Do not add a second SPF record: Cloudflare already publishes one for Email Routing. To allow your SMTP provider, ask it for the correct include and edit that SPF record in Cloudflare.</p>
                </div>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Save settings</button></div>
        </form>
    </div>

    <div class="space-y-6">
        <div class="card card-body space-y-3 text-sm">
            <h2 class="card-title">How it works</h2>
            <ol class="list-decimal space-y-2 pl-5 text-slate-600">
                <li>Connect Cloudflare under <a href="{{ route('admin.cloudflare') }}" class="font-medium text-brand hover:underline">Cloudflare</a>. Your domains are imported.</li>
                <li>Open a domain and turn on <strong>Mail</strong>. The app deploys its Worker, turns on Email Routing and sends every address of that domain to this server.</li>
                <li>Customers buy email accounts on that domain. Mail arrives in the built-in webmail.</li>
            </ol>
            <p class="text-xs text-slate-500">The Cloudflare API token needs these permissions: Zone · Zone Read, Zone · DNS Edit, Zone · Email Routing Rules Edit, Zone · Zone Settings Edit and Account · Workers Scripts Edit.</p>
        </div>

        <div class="card card-body space-y-3 text-sm">
            <h2 class="card-title">Inbound address</h2>
            <p class="text-xs text-slate-500">The Worker posts each message here, signed with a secret that never leaves the server.</p>
            <p class="break-all rounded bg-slate-50 px-3 py-2 font-mono text-xs">{{ $inboundUrl }}</p>
            <form method="POST" action="{{ route('admin.mail-server.secret') }}" onsubmit="return confirm('Create a new signing secret? The Worker is updated automatically.')">@csrf<button class="btn-secondary btn-sm w-full">Create new signing secret</button></form>
        </div>
    </div>
</div>
@endsection
