@extends('layouts.admin')
@section('title', 'Add domain')
@section('content')
<x-page-header title="Add platform domain" eyebrow="Domains & DNS" />
<form method="POST" action="{{ route('admin.domains.store') }}" class="card max-w-4xl">
    @csrf
    <div class="card-body">
        @if ($connections->isNotEmpty())
            <div class="mb-6 rounded-lg border border-sky-200 bg-sky-50 p-4">
                <label class="label" for="cloudflare_connection_id">Create in Cloudflare</label>
                <select id="cloudflare_connection_id" name="cloudflare_connection_id" class="input sm:w-80">
                    <option value="">— do not create a zone —</option>
                    @foreach ($connections as $c)<option value="{{ $c->id }}" @selected(old('cloudflare_connection_id', $loop->first ? $c->id : null) == $c->id)>{{ $c->name }}{{ $c->account_id ? ' · '.$c->account_id : '' }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-sky-900">If “Cloudflare zone” below is left empty, the domain is added to this Cloudflare account directly and you get the two nameservers to set at your registrar. An existing zone with the same name is reused.</p>
            </div>
        @endif
        @include('admin.domains._settings')
        <h3 class="mt-6 mb-3 text-sm font-semibold text-slate-900">Initial services</h3>
        <p class="mb-3 text-xs text-slate-500">Turned on services are set up straight away: customers can register names (their DNS records are created in Cloudflare), and Mail sets up Cloudflare Email Routing to the built-in mail server.</p>
        <div class="flex flex-wrap gap-6">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="subdomain_enabled" value="1" class="checkbox" @checked(old('subdomain_enabled', true))> Domain service</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="mail_enabled" value="1" class="checkbox" @checked(old('mail_enabled', true))> Mail service</label>
        </div>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('admin.domains') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Add domain</button></div>
</form>
@endsection
