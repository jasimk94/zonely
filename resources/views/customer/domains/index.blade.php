@extends('layouts.app')
@section('title', 'My own domains')
@section('content')
<x-page-header title="My own domains" eyebrow="Domains" subtitle="Bring your own domain. Ownership is verified with a DNS TXT record before it can be used." />
<div class="grid gap-6 lg:grid-cols-3">
    <div class="card lg:col-span-2">
        @if ($domains->isEmpty())
            <x-empty title="No domains added" text="Add a domain you own to use it for mail on supported plans." />
        @else
            <div class="table-wrap"><table class="table" data-stack>
                <thead><tr><th>Domain</th><th>Ownership</th><th>DNS</th><th>Services</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach ($domains as $d)
                    <tr>
                        <td data-label="Domain"><a href="{{ route('dashboard.domains.show', $d) }}" class="font-mono font-medium">{{ $d->displayName() }}</a></td>
                        <td data-label="Ownership"><x-badge :status="$d->verification_status" /></td>
                        <td data-label="DNS">{{ $d->dns_mode === 'cloudflare' ? 'Cloudflare' : 'Manual' }}</td>
                        <td data-label="Services"><div class="flex flex-wrap gap-1"><x-switch-badge :on="$d->subdomainEnabled()" label="Subdomain" /><x-switch-badge :on="$d->mailEnabled()" label="Mail" /></div></td>
                        <td class="text-right"><a href="{{ route('dashboard.domains.show', $d) }}" class="btn-ghost btn-sm">Manage</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
    <div class="space-y-6">
        <form method="POST" action="{{ route('dashboard.domains.store') }}" class="card card-body space-y-4">
            @csrf
            <h2 class="card-title">Add a domain</h2>
            <p class="text-xs text-slate-500">Custom domains on your plan: {{ $domains->count() }} / {{ $limit ?? '∞' }}</p>
            <x-field name="name" label="Domain name" placeholder="example.com" required />
            @php $zones = $connections->flatMap(fn ($c) => $c->zones()->where('status', 'active')->get()); @endphp
            @if ($zones->isNotEmpty())
                <div><label class="label" for="zone">DNS management</label><select id="zone" name="zone" class="input"><option value="">Manual — I'll add records myself</option>@foreach ($zones as $z)<option value="{{ $z->id }}">Cloudflare zone: {{ $z->name }}</option>@endforeach</select></div>
            @endif
            <button class="btn-primary w-full">Add domain</button>
        </form>
        <form method="POST" action="{{ route('dashboard.domains.cloudflare') }}" class="card card-body space-y-4" x-data="{ open: {{ $errors->has('api_token') ? 'true' : 'false' }} }">
            @csrf
            <div class="flex items-center justify-between"><h2 class="card-title">Cloudflare</h2><button type="button" @click="open = !open" class="btn-ghost btn-sm">{{ $connections->isEmpty() ? 'Connect' : 'Add another' }}</button></div>
            @foreach ($connections as $c)<p class="flex items-center justify-between text-sm"><span>{{ $c->name }} · {{ $c->zones_count }} zone(s)</span><x-badge :status="$c->status" /></p>@endforeach
            <div x-show="open" x-cloak class="space-y-3">
                <p class="text-xs text-slate-500">Create a Cloudflare <strong>API token</strong> limited to <em>Zone:Read</em> and <em>DNS:Edit</em> for the zones you want to use. Never use your Global API Key. The token is stored encrypted.</p>
                <x-field name="name" label="Connection name" value="My Cloudflare" required />
                <x-field name="api_token" label="API token" type="password" required autocomplete="off" />
                <x-field name="account_id" label="Account ID (optional)" />
                <button class="btn-secondary w-full">Verify & connect</button>
            </div>
        </form>
    </div>
</div>
@endsection
