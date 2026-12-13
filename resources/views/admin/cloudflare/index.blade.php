@extends('layouts.admin')
@section('title', 'Cloudflare')
@section('content')
<x-page-header title="Cloudflare" eyebrow="Domains & DNS" subtitle="Connect once with an API token. Every domain in your Cloudflare account is then listed automatically in Domain inventory, and DNS and mail records are created for you." />
@if ($fake)<div class="mb-6 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">Test mode (CLOUDFLARE_DRIVER=fake): no real Cloudflare calls are made. Add test zones below to try the flow.</div>@endif
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        @forelse ($connections as $c)
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ $c->name }}</h2>
                        <p class="text-xs text-slate-500">Token •••• · {{ $c->account_id ? 'Account '.$c->account_id : 'Account not detected yet' }} · verified {{ $c->last_verified_at?->diffForHumans() ?? 'never' }} · auto-sync every hour</p>
                        @if ($c->last_error)<p class="text-xs text-rose-600">{{ $c->last_error }}</p>@endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2"><x-badge :status="$c->status" />
                        <form method="POST" action="{{ route('admin.cloudflare.sync', $c) }}">@csrf<button class="btn-primary btn-sm">Sync domains now</button></form>
                        <form method="POST" action="{{ route('admin.cloudflare.verify', $c) }}">@csrf<button class="btn-secondary btn-sm">Verify token</button></form>
                        <form method="POST" action="{{ route('admin.cloudflare.destroy', $c) }}" data-confirm="Disconnect this Cloudflare account? It is blocked while domains still use its zones.">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-rose-600">Disconnect</button></form>
                    </div>
                </div>
                <div class="table-wrap"><table class="table" data-stack>
                    <thead><tr><th>Domain (zone)</th><th>Cloudflare status</th><th>Nameservers</th><th>In inventory</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($c->zones as $z)
                        <tr>
                            <td data-label="Domain" class="font-mono">{{ $z->name }}</td>
                            <td data-label="Status"><x-badge :status="$z->status" /></td>
                            <td data-label="Nameservers" class="font-mono text-xs">{{ implode(', ', $z->name_servers ?? []) }}</td>
                            <td data-label="In inventory">
                                @forelse ($z->domains as $d)
                                    <a class="font-medium text-brand hover:underline" href="{{ route('admin.domains.show', $d) }}">Manage</a>
                                @empty
                                    <span class="text-xs text-slate-500">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-slate-500">No domains yet. Click “Sync domains now”.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                @if ($fake)
                    <form method="POST" action="{{ route('admin.cloudflare.zones.store', $c) }}" class="flex gap-2 border-t border-slate-100 p-4">@csrf<input name="name" class="input" placeholder="example.test" required aria-label="Zone name"><button class="btn-secondary">Add test zone</button></form>
                @endif
            </div>
        @empty
            <div class="card"><x-empty title="Cloudflare is not connected" text="Paste an API token on the right. All your Cloudflare domains will appear in Domain inventory automatically." /></div>
        @endforelse
    </div>
    <div class="space-y-6 self-start">
        <form method="POST" action="{{ route('admin.cloudflare.store') }}" class="card card-body space-y-3">
            @csrf
            <h2 class="card-title">{{ $connections->isEmpty() ? 'Connect Cloudflare' : 'Connect another account' }}</h2>
            <x-field name="api_token" label="API token" type="password" required autocomplete="off" />
            <x-field name="name" label="Label (optional)" placeholder="Cloudflare" />
            <button class="btn-primary w-full">Connect &amp; import domains</button>
        </form>
        <div class="card card-body space-y-2 text-sm text-slate-600">
            <h3 class="font-semibold text-slate-900">How to create the token</h3>
            <ol class="list-decimal space-y-1 pl-5">
                <li>Cloudflare → My Profile → <strong>API Tokens</strong> → Create Token → <strong>Create Custom Token</strong>.</li>
                <li>Add these permissions:
                    <ul class="mt-1 list-disc pl-5 text-xs">
                        <li>Zone → Zone → Read</li>
                        <li>Zone → DNS → Edit</li>
                        <li>Zone → Email Routing Rules → Edit</li>
                        <li>Zone → Zone Settings → Edit</li>
                        <li>Account → Workers Scripts → Edit</li>
                    </ul>
                </li>
                <li>Zone Resources: <em>All zones</em> (or the zones you sell). Account Resources: your account.</li>
                <li>Create, copy the token and paste it here. It is stored encrypted and never shown again.</li>
            </ol>
            <p class="text-xs text-slate-500">The last three permissions let the built-in mail server receive email for your domains automatically (Cloudflare Email Routing). Only Zone Read and DNS Edit are needed for domains alone.</p>
        </div>
    </div>
</div>
@endsection
