@extends('layouts.admin')
@section('title', 'Customers')
@section('content')
<x-page-header title="Customers & staff" eyebrow="People" />
<div class="grid gap-6 lg:grid-cols-4">
    <div class="card lg:col-span-3">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
            <input name="q" value="{{ request('q') }}" class="input sm:flex-1" placeholder="Name or email…" aria-label="Search">
            <select name="role" class="input sm:w-40" aria-label="Role"><option value="">Any role</option>@foreach (['customer', 'reseller', 'staff', 'admin', 'super_admin'] as $r)<option @selected(request('role') === $r)>{{ $r }}</option>@endforeach</select>
            <select name="status" class="input sm:w-40" aria-label="Status"><option value="">Any status</option>@foreach (['active', 'suspended', 'pending_deletion'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select>
            <button class="btn-secondary">Filter</button>
        </form>
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>User</th><th>Role</th><th>Tenant</th><th>Status</th><th>Joined</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($users as $u)
                <tr>
                    <td data-label="User"><a href="{{ route('admin.customers.show', $u) }}" class="font-medium">{{ $u->name }}</a><span class="block text-xs text-slate-500">{{ $u->email }}</span></td>
                    <td data-label="Role">{{ str_replace('_', ' ', $u->role) }}</td>
                    <td data-label="Tenant" class="text-xs">{{ $u->tenant?->name ?? '—' }}</td>
                    <td data-label="Status"><x-badge :status="$u->status" /></td>
                    <td data-label="Joined" class="text-xs">{{ $u->created_at->toFormattedDateString() }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $users->links() }}</div>
    </div>
    @if (auth()->user()->hasPermission('customers.manage'))
    <form method="POST" action="{{ route('admin.customers.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <h2 class="card-title">Add user</h2>
        <x-field name="name" label="Name" required />
        <x-field name="email" label="Email" type="email" required />
        <div><label class="label" for="role">Role</label><select id="role" name="role" class="input">@foreach (['customer', 'reseller', 'staff'] as $r)<option>{{ $r }}</option>@endforeach @if (auth()->user()->isSuperAdmin())<option>admin</option>@endif</select></div>
        <div><label class="label" for="tenant_id">Tenant</label><select id="tenant_id" name="tenant_id" class="input"><option value="">—</option>@foreach ($tenants as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <p class="text-xs text-slate-500">A password-reset link is emailed so the user sets their own password.</p>
        <button class="btn-primary w-full">Create user</button>
    </form>
    @endif
</div>
@endsection
