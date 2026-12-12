@extends('layouts.app')
@section('title', 'Create subdomain')
@section('content')
<x-page-header title="Create subdomain" eyebrow="Subdomain" />
@if ($domains->isEmpty())
    <div class="card"><x-empty title="No parent domain available" text="Subdomain service isn't available for your account right now. You may have reached your plan limit, or no domain has subdomains enabled."><a href="{{ route('dashboard.billing.plans') }}" class="btn-secondary btn-sm">View plans</a></x-empty></div>
@else
@php
    $opts = $domains->map(fn ($d) => ['id' => $d->public_id, 'name' => $d->displayName(), 'type' => $d->subdomain_record_type, 'custom' => $d->allow_custom_target && $customTargetPlan])->values();
@endphp
<form method="POST" action="{{ route('dashboard.subdomains.store') }}" class="card max-w-2xl" x-data="{ domains: @js($opts), domain: @js(old('domain', $selected ?? $opts[0]['id'])), label: @js(old('label', '')), get d() { return this.domains.find(x => x.id === this.domain) || this.domains[0] } }">
    @csrf
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <div class="card-body space-y-5">
        <div>
            <label class="label" for="label">Subdomain name</label>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-stretch">
                <input id="label" name="label" x-model="label" class="input font-mono sm:flex-1" required maxlength="63" pattern="[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?" autocomplete="off" placeholder="myproject">
                <select name="domain" x-model="domain" class="input font-mono sm:w-64" aria-label="Parent domain">
                    <template x-for="o in domains" :key="o.id"><option :value="o.id" x-text="'.' + o.name" :selected="o.id === domain"></option></template>
                </select>
            </div>
            <p class="hint">Letters, numbers and hyphens. Cannot start or end with a hyphen.</p>
            @error('label')<p class="error">{{ $message }}</p>@enderror @error('domain')<p class="error">{{ $message }}</p>@enderror
            <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 font-mono text-sm text-slate-700" x-show="label">→ <span x-text="label.toLowerCase() + '.' + d.name"></span></p>
        </div>
        <template x-if="d.custom">
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="record_type">Record type</label><select id="record_type" name="record_type" class="input"><option>CNAME</option><option>A</option><option>AAAA</option></select></div>
                <div class="sm:col-span-2"><label class="label" for="target">Target</label><input id="target" name="target" class="input font-mono" value="{{ old('target') }}" placeholder="app.example.net or 203.0.113.10"><p class="hint">Leave empty to use the platform default. Private and internal addresses are rejected.</p></div>
            </div>
        </template>
        <p x-show="!d.custom" class="text-sm text-slate-500">This subdomain will point to the platform's default target for this domain. You can manage extra DNS records after creation if your plan allows it.</p>
        @error('target')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('dashboard.subdomains') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Create subdomain</button></div>
</form>
@endif
@endsection
