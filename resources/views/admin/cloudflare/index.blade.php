@extends('layouts.admin')
@section('title', 'Cloudflare')
@section('content')
<x-page-header title="Cloudflare" eyebrow="Domains & DNS" subtitle="Connect once with an API token. Every domain in your Cloudflare account is then listed automatically in Domain inventory, and DNS and mail records are created for you." />
<form method="POST" action="{{ route('admin.cloudflare.mode') }}" class="mb-6 flex flex-col gap-3 rounded-lg border px-4 py-3 text-sm sm:flex-row sm:items-center {{ $fake ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-emerald-200 bg-emerald-50 text-emerald-900' }}">
    @csrf @method('PUT')
    <p class="flex-1">
        @if ($fake)
            <strong>Test mode:</strong> nothing is sent to Cloudflare. Zones, nameservers (ada/bob.ns.cloudflare.com) and mail setup are simulated. Switch to <strong>Real</strong> to work with your Cloudflare account; test zones are then replaced by the real zones of the same name.
        @else
            <strong>Real mode:</strong> zones, nameservers, DNS and mail routing come from and go to your Cloudflare account.
        @endif
    </p>
    <input type="hidden" name="mode" value="{{ $fake ? 'real' : 'test' }}">
    @if ($fake)
        <button class="btn-primary">Switch to Real Cloudflare</button>
    @else
        <button class="btn-ghost btn-sm" data-confirm="Switch to test mode? Nothing will be sent to Cloudflare until you switch back.">Use test mode</button>
    @endif
</form>
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        @forelse ($connections as $c)
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ $c->name }}</h2>
                        <p class="text-xs text-slate-500">Token •••• · {{ $c->account_id ? 'Account '.$c->account_id : 'Account not detected yet' }} · verified {{ $c->last_verified_at?->diffForHumans() ?? 'never' }} · auto-sync</p>
                        @if ($c->last_error)<p class="text-xs text-rose-600">{{ $c->last_error }}</p>@endif
                        @if (session('cf_permissions.connection') === $c->id)
                            <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs">
                                <p class="mb-1 font-medium text-slate-700">Token permissions{{ session('cf_permissions.zone') ? ' (checked on '.session('cf_permissions.zone').')' : '' }}</p>
                                <ul class="space-y-0.5">
                                    @foreach (session('cf_permissions.checks') as $check)
                                        <li class="{{ $check['ok'] ? 'text-emerald-700' : 'text-rose-700' }}">{{ $check['ok'] ? '✓' : '✕' }} {{ $check['permission'] }} — {{ $check['detail'] }}</li>
                                    @endforeach
                                </ul>
                                <p class="mt-1 text-slate-500">A ✓ means Cloudflare allows reading; Cloudflare only proves “Edit” when a change is made. Add any ✕ permission to the token in Cloudflare → My Profile → API Tokens → Edit, then click “Retry failed setups”.</p>
                            </div>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2"><x-badge :status="$c->status" />
                        <form method="POST" action="{{ route('admin.cloudflare.sync', $c) }}">@csrf<button class="btn-primary btn-sm">Sync domains now</button></form>
                        <form method="POST" action="{{ route('admin.cloudflare.verify', $c) }}">@csrf<button class="btn-secondary btn-sm">Verify token</button></form>
                        <form method="POST" action="{{ route('admin.cloudflare.permissions', $c) }}">@csrf<button class="btn-secondary btn-sm">Check permissions</button></form>
                        <div x-data="{ open: {{ $errors->has('api_token') ? 'true' : 'false' }} }" class="relative">
                            <button type="button" class="btn-ghost btn-sm" @click="open = !open">Replace token</button>
                            <form x-show="open" x-cloak @click.outside="open = false" method="POST" action="{{ route('admin.cloudflare.token', $c) }}" class="absolute right-0 z-20 mt-2 w-80 space-y-2 rounded-lg border border-slate-200 bg-white p-4 text-sm shadow-lg">
                                @csrf @method('PUT')
                                <label class="label" for="token-{{ $c->id }}">New API token</label>
                                <input id="token-{{ $c->id }}" name="api_token" type="password" class="input font-mono" autocomplete="off" required minlength="20">
                                @error('api_token')<p class="error">{{ $message }}</p>@enderror
                                <p class="text-xs text-slate-500">Stored encrypted. The app verifies it, syncs your zones and runs every failed setup again. (If you only edit the permissions of the current token in Cloudflare, you do not need to replace it: click “Retry failed setups”.)</p>
                                <button class="btn-primary btn-sm w-full">Save token</button>
                            </form>
                        </div>
                        <div x-data="{ open: false, typed: '' }" class="relative">
                            <button type="button" class="btn-ghost btn-sm text-rose-600" @click="open = !open">Delete</button>
                            <form x-show="open" x-cloak @click.outside="open = false" method="POST" action="{{ route('admin.cloudflare.destroy', $c) }}" class="absolute right-0 z-20 mt-2 w-72 space-y-2 rounded-lg border border-rose-200 bg-white p-4 text-sm shadow-lg">
                                @csrf @method('DELETE')
                                <p class="text-slate-600">Removes this connection. Its {{ $c->zones->sum(fn ($z) => $z->domains->count()) }} domain(s) stay on the platform, unlinked from Cloudflare. Nothing is deleted at Cloudflare.</p>
                                <label class="label" for="confirm-{{ $c->id }}">Type <span class="font-mono">DELETE</span></label>
                                <input id="confirm-{{ $c->id }}" name="confirm" x-model="typed" class="input font-mono" autocomplete="off" required>
                                <button class="btn-danger btn-sm w-full" :disabled="typed !== 'DELETE'">Delete connection</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="table-wrap"><table class="table" data-stack>
                    <thead><tr><th>Domain (zone)</th><th>Cloudflare status</th><th>Nameservers</th><th>Domain</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($c->zones as $z)
                        <tr>
                            <td data-label="Domain" class="font-mono">{{ $z->name }}</td>
                            <td data-label="Status"><x-badge :status="$z->status" /></td>
                            <td data-label="Nameservers" class="font-mono text-xs">{{ implode(', ', $z->name_servers ?? []) }}</td>
                            <td data-label="In inventory">
                                @forelse ($z->domains as $d)
                                    <a class="font-medium text-brand hover:underline" href="{{ route('admin.domains.show', $d) }}">Manage &amp; test</a>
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
                <form method="POST" action="{{ route('admin.cloudflare.domains.store', $c) }}" class="space-y-3 border-t border-slate-100 p-4">
                    @csrf
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input name="name" class="input font-mono" placeholder="newdomain.com" required aria-label="Domain to add">
                        <button class="btn-primary whitespace-nowrap">Add domain to Cloudflare</button>
                    </div>
                    <div class="flex flex-wrap gap-5 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" name="subdomain_enabled" value="1" class="checkbox" checked> Turn on Domain service</label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="mail_enabled" value="1" class="checkbox" checked> Turn on Mail (sets up Email Routing)</label>
                    </div>
                    <p class="text-xs text-slate-500">Creates the zone in this Cloudflare account{{ $fake ? ' (test mode: simulated)' : '' }} and shows the two nameservers to set at your registrar. Needs the token permission Zone → Zone → Edit.</p>
                </form>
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
                <li>Open <a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener" class="font-medium text-brand underline">Cloudflare → My Profile → API Tokens</a> → Create Token → <strong>Create Custom Token</strong>. To fix an existing token, click <strong>Edit</strong> next to it instead; the token value stays the same.</li>
                <li>Add these permissions:
                    <ul class="mt-1 list-disc pl-5 text-xs">
                        <li>Zone → Zone → Edit (to add or delete domains; Read is enough otherwise)</li>
                        <li>Zone → DNS → Edit</li>
                        <li>Zone → Email Routing Rules → Edit</li>
                        <li>Zone → Zone Settings → Edit</li>
                        <li>Account → Workers Scripts → Edit</li>
                        <li>Account → Workers KV Storage → Edit (incoming mail when the site is not public, e.g. local PC)</li>
                    </ul>
                </li>
                <li>Zone Resources: <em>All zones</em> (or the zones you sell). Account Resources: your account.</li>
                <li>Create, copy the token and paste it here. It is stored encrypted and never shown again.</li>
            </ol>
            <form method="POST" action="{{ route('admin.cloudflare.retry-failed') }}" class="pt-1">@csrf<button class="btn-secondary btn-sm w-full">Retry failed setups (domains &amp; mail)</button></form>
            <p class="text-xs text-slate-500">The last four permissions let the built-in mail server receive email for your domains automatically (Cloudflare Email Routing). Customer domains need Zone → DNS → Edit; without it their setup fails with “rejected the API token”.</p>
        </div>
    </div>
</div>
@endsection
