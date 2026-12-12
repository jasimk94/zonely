@extends('layouts.app')
@section('title', $domain->displayName())
@section('content')
<x-page-header :title="$domain->displayName()" eyebrow="My domain">
    <x-slot:actions>
        <form method="POST" action="{{ route('dashboard.domains.destroy', $domain) }}" data-confirm="Remove this domain from your account? DNS at your provider is not changed.">@csrf @method('DELETE')<button class="btn-ghost text-rose-600">Remove</button></form>
    </x-slot:actions>
</x-page-header>
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Ownership verification</h2><x-badge :status="$domain->verification_status" /></div>
            @if ($domain->isVerified())
                <p class="p-6 text-sm text-emerald-700">Verified {{ $domain->verified_at?->toDayDateTimeString() }}.</p>
            @elseif ($verification)
                <div class="space-y-4 p-6 text-sm">
                    <p class="text-slate-600">Add this TXT record at your DNS provider{{ $domain->dns_mode === 'cloudflare' ? ' (we tried to add it automatically through your Cloudflare connection)' : '' }}:</p>
                    <dl class="grid gap-3 rounded-lg bg-slate-50 p-4 sm:grid-cols-[auto_1fr]">
                        <dt class="text-slate-500">Type</dt><dd class="font-mono">TXT</dd>
                        <dt class="text-slate-500">Name</dt><dd class="flex items-center gap-2 font-mono break-all">{{ $verification->record_name }} <button type="button" class="btn-ghost btn-sm" data-copy="{{ $verification->record_name }}">Copy</button></dd>
                        <dt class="text-slate-500">Value</dt><dd class="flex items-center gap-2 font-mono break-all">{{ $verification->token }} <button type="button" class="btn-ghost btn-sm" data-copy="{{ $verification->token }}">Copy</button></dd>
                    </dl>
                    <p class="text-xs text-slate-500">Last checked: {{ $verification->last_checked_at?->diffForHumans() ?? 'never' }}{{ $verification->last_result ? ' — '.$verification->last_result : '' }}. Token expires {{ $verification->expires_at?->toFormattedDateString() ?? 'never' }}.</p>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('dashboard.domains.verify', $domain) }}">@csrf<button class="btn-primary">Check now</button></form>
                        <form method="POST" action="{{ route('dashboard.domains.regenerate', $domain) }}">@csrf<button class="btn-secondary">New token</button></form>
                    </div>
                </div>
            @endif
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Nameservers</h2></div>
            <div class="space-y-3 p-6 text-sm">
                @if ($domain->zone)
                    <p class="text-slate-600">Cloudflare assigned these nameservers to the zone. Set them at your <strong>domain registrar</strong> if you want Cloudflare to answer for this domain:</p>
                    <ul class="font-mono">@foreach ($domain->zone->name_servers ?? [] as $ns)<li>{{ $ns }}</li>@endforeach</ul>
                @endif
                <p class="text-slate-600">Current nameservers (public lookup): <span class="font-mono">{{ $currentNameservers ? implode(', ', $currentNameservers) : 'unknown' }}</span></p>
                <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">Editing DNS records here or in Cloudflare does not change nameservers at your registrar. {{ $registrarConnected ? '' : 'No registrar integration is connected, so nameserver changes must be made at your registrar.' }}</p>
            </div>
        </div>
    </div>
    <div class="card card-body space-y-3 self-start text-sm">
        <h2 class="card-title">Services</h2>
        <div class="flex flex-wrap gap-1.5"><x-switch-badge :on="$domain->subdomainEnabled()" label="Subdomain" /><x-switch-badge :on="$domain->mailEnabled()" label="Mail" /></div>
        <p class="text-xs text-slate-500">Services on your own domain are enabled by the platform after verification and depend on your plan. Ask support to enable mail for this domain.</p>
        @if ($domain->mailDomain)<a href="{{ route('dashboard.mail.dns') }}" class="btn-secondary btn-sm">Mail DNS records</a>@endif
    </div>
</div>
@endsection
