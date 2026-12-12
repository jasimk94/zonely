@extends('layouts.admin')
@section('title', 'Add domain')
@section('content')
<x-page-header title="Add platform domain" eyebrow="Domains & DNS" />
<form method="POST" action="{{ route('admin.domains.store') }}" class="card max-w-4xl">
    @csrf
    <div class="card-body">
        @include('admin.domains._settings')
        <h3 class="mt-6 mb-3 text-sm font-semibold text-slate-900">Initial services</h3>
        <p class="mb-3 text-xs text-slate-500">Both services are OFF by default. Enable only what this domain should offer.</p>
        <div class="flex flex-wrap gap-6">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="subdomain_enabled" value="1" class="checkbox"> Subdomain service</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="mail_enabled" value="1" class="checkbox"> Mail service</label>
        </div>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('admin.domains') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Add domain</button></div>
</form>
@endsection
