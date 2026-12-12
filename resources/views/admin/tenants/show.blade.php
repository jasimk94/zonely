@extends('layouts.admin')
@section('title', $tenant->name)
@section('content')
@php $b = $tenant->branding; @endphp
<x-page-header :title="$tenant->name" eyebrow="Tenant" :subtitle="$tenant->slug" />
<div class="grid gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.tenants.update', $tenant) }}" class="card card-body space-y-3">
        @csrf @method('PUT')
        <h2 class="card-title">Account</h2>
        <x-field name="name" label="Name" :value="$tenant->name" required />
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label" for="status">Status</label><select id="status" name="status" class="input">@foreach (['active', 'suspended'] as $s)<option @selected($tenant->status === $s)>{{ $s }}</option>@endforeach</select></div>
            <x-field name="markup_percent" label="Markup %" type="number" step="0.01" :value="$tenant->markup_percent" required />
        </div>
        <x-field name="support_email" label="Support email" type="email" :value="$tenant->support_email" />
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="white_label_enabled" value="0"><input type="checkbox" name="white_label_enabled" value="1" class="checkbox" @checked($tenant->white_label_enabled)> White-label enabled</label>
        <button class="btn-primary">Save</button>
    </form>
    <form method="POST" action="{{ route('admin.tenants.branding', $tenant) }}" enctype="multipart/form-data" class="card card-body space-y-3">
        @csrf @method('PUT')
        <h2 class="card-title">Branding</h2>
        <x-field name="brand_name" label="Brand name" :value="$b?->brand_name ?? $tenant->name" required />
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label" for="primary_color">Primary colour</label><input type="color" id="primary_color" name="primary_color" value="{{ $b?->primary_color ?? '#4F46E5' }}" class="input h-10 p-1"></div>
            <div><label class="label" for="accent_color">Accent colour</label><input type="color" id="accent_color" name="accent_color" value="{{ $b?->accent_color ?? '#0EA5E9' }}" class="input h-10 p-1"></div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2"><x-field name="support_email" label="Support email" type="email" :value="$b?->support_email" /><x-field name="support_url" label="Support URL" :value="$b?->support_url" /></div>
        <div class="grid gap-3 sm:grid-cols-2"><div><label class="label" for="logo">Logo</label><input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" class="text-sm"></div><div><label class="label" for="favicon">Favicon</label><input type="file" id="favicon" name="favicon" accept="image/png,image/x-icon" class="text-sm"></div></div>
        <x-field name="portal_domain" label="Portal domain" :value="$b?->portal_domain" placeholder="portal.reseller.com" />
        @if ($b?->portal_domain)
            <div class="rounded-lg bg-slate-50 p-3 text-xs"><p>Status: <x-badge :status="$b->portal_domain_status" /></p>@if ($b->portal_domain_status !== 'verified')<p class="mt-2">TXT <span class="font-mono">_zonely-portal.{{ $b->portal_domain }}</span> = <span class="break-all font-mono">{{ $b->portal_verification_token }}</span>, and point the domain to this platform with a CNAME.</p>@endif</div>
        @endif
        <button class="btn-primary">Save branding</button>
    </form>
</div>
@if ($b?->portal_domain && $b->portal_domain_status !== 'verified')
    <form method="POST" action="{{ route('admin.tenants.portal.verify', $tenant) }}" class="mt-4">@csrf<button class="btn-secondary">Verify portal domain</button></form>
@endif
<div class="card mt-6">
    <div class="card-header"><h2 class="card-title">Customers ({{ $customers->count() }})</h2></div>
    <ul class="divide-y divide-slate-100 text-sm">@forelse ($customers as $c)<li class="flex justify-between px-5 py-3"><a href="{{ route('admin.customers.show', $c) }}">{{ $c->name }}</a><span class="text-slate-500">{{ $c->email }}</span></li>@empty<li class="px-5 py-4 text-slate-500">No customers.</li>@endforelse</ul>
</div>
@endsection
