@extends('layouts.admin')
@section('title', 'Tenants')
@section('content')
<x-page-header title="Tenants / resellers" eyebrow="People" />
<div class="grid gap-6 lg:grid-cols-4">
    <div class="card lg:col-span-3">
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Tenant</th><th>Users</th><th>White-label</th><th>Markup</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($tenants as $t)
                <tr><td data-label="Tenant"><a href="{{ route('admin.tenants.show', $t) }}" class="font-medium">{{ $t->name }}</a><span class="block text-xs text-slate-500">{{ $t->slug }}{{ $t->branding?->portal_domain ? ' · '.$t->branding->portal_domain : '' }}</span></td>
                <td data-label="Users">{{ $t->users_count }}</td><td data-label="White-label">{{ $t->white_label_enabled ? 'Yes' : 'No' }}</td><td data-label="Markup">{{ (float) $t->markup_percent }}%</td><td data-label="Status"><x-badge :status="$t->status" /></td></tr>
            @empty
                <tr><td colspan="5"><x-empty title="No tenants" /></td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="p-4">{{ $tenants->links() }}</div>
    </div>
    <form method="POST" action="{{ route('admin.tenants.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <h2 class="card-title">New tenant</h2>
        <x-field name="name" label="Name" required />
        <x-field name="slug" label="Slug" required />
        <x-field name="owner_email" label="Owner email (existing user)" type="email" />
        <x-field name="markup_percent" label="Markup %" type="number" step="0.01" value="0" />
        <button class="btn-primary w-full">Create tenant</button>
    </form>
</div>
@endsection
