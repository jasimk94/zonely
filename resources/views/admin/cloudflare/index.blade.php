@extends('layouts.admin')
@section('title', 'Cloudflare')
@section('content')
<x-page-header title="Cloudflare connections" eyebrow="Domains & DNS" subtitle="Scoped API tokens only (Zone:Read + DNS:Edit). The Global API Key is never accepted. Tokens are stored encrypted and never shown again." />
@if ($fake)<div class="mb-6 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">Fake DNS driver is active (CLOUDFLARE_DRIVER=fake). No real Cloudflare API calls are made; you can add local zones for testing.</div>@endif
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        @forelse ($connections as $c)
            <div class="card">
                <div class="card-header">
                    <div><h2 class="card-title">{{ $c->name }}</h2><p class="text-xs text-slate-500">{{ $c->type }} · token •••• · {{ $c->account_id ? 'account '.$c->account_id : 'no account id' }} · verified {{ $c->last_verified_at?->diffForHumans() ?? 'never' }}</p>@if ($c->last_error)<p class="text-xs text-rose-600">{{ $c->last_error }}</p>@endif</div>
                    <div class="flex flex-wrap items-center gap-2"><x-badge :status="$c->status" />
                        <form method="POST" action="{{ route('admin.cloudflare.verify', $c) }}">@csrf<button class="btn-secondary btn-sm">Verify</button></form>
                        <form method="POST" action="{{ route('admin.cloudflare.sync', $c) }}">@csrf<button class="btn-secondary btn-sm">Sync zones</button></form>
                        <form method="POST" action="{{ route('admin.cloudflare.destroy', $c) }}" data-confirm="Remove this connection? Zones in use by domains block removal.">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-rose-600">Remove</button></form>
                    </div>
                </div>
                <div class="table-wrap"><table class="table" data-stack>
                    <thead><tr><th>Zone</th><th>Status</th><th>Nameservers</th><th>Domains</th><th>Synced</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($c->zones as $z)
                        <tr><td data-label="Zone" class="font-mono">{{ $z->name }}</td><td data-label="Status"><x-badge :status="$z->status" /></td><td data-label="Nameservers" class="font-mono text-xs">{{ implode(', ', $z->name_servers ?? []) }}</td><td data-label="Domains">{{ $z->domains_count }}</td><td data-label="Synced" class="text-xs">{{ $z->last_synced_at?->diffForHumans() ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-slate-500">No zones. Click “Sync zones”.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                @if ($fake)
                    <form method="POST" action="{{ route('admin.cloudflare.zones.store', $c) }}" class="flex gap-2 border-t border-slate-100 p-4">@csrf<input name="name" class="input" placeholder="example.test" required aria-label="Zone name"><button class="btn-secondary">Add local zone</button></form>
                @endif
            </div>
        @empty
            <div class="card"><x-empty title="No Cloudflare connections" text="Add a scoped API token to manage DNS for platform domains." /></div>
        @endforelse
    </div>
    <form method="POST" action="{{ route('admin.cloudflare.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <h2 class="card-title">Add connection</h2>
        <x-field name="name" label="Name" required placeholder="Main account" />
        <x-field name="api_token" label="API token" type="password" required autocomplete="off" />
        <x-field name="account_id" label="Account ID (optional)" />
        <p class="text-xs text-slate-500">Create the token in Cloudflare under My Profile → API Tokens with permissions Zone → Zone → Read and Zone → DNS → Edit, limited to the zones you need.</p>
        <button class="btn-primary w-full">Verify & save</button>
    </form>
</div>
@endsection
