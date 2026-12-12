@extends('layouts.admin')
@section('title', 'Roles & staff')
@section('content')
<x-page-header title="Roles & staff" eyebrow="System" />
<div class="card mb-6">
    <div class="card-header"><h2 class="card-title">Staff accounts</h2><a href="{{ route('admin.customers') }}" class="text-sm">Add via Customers</a></div>
    <ul class="divide-y divide-slate-100 text-sm">@foreach ($staff as $s)<li class="flex justify-between px-5 py-3"><a href="{{ route('admin.customers.show', $s) }}">{{ $s->name }} <span class="text-slate-500">{{ $s->email }}</span></a><span class="text-xs">{{ str_replace('_', ' ', $s->role) }} · 2FA {{ $s->two_factor_confirmed_at ? 'on' : 'off' }}</span></li>@endforeach</ul>
</div>
<div class="grid gap-6 lg:grid-cols-2">
    @foreach ($roles as $role)
        <form method="POST" action="{{ route('admin.roles.update', $role) }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">{{ str_replace('_', ' ', $role->name) }}</h2>@if ($role->name === 'super_admin')<span class="text-xs text-slate-500">all permissions</span>@endif</div>
            <div class="grid gap-2 p-6 text-sm sm:grid-cols-2">
                @foreach ($permissions as $p)
                    <label class="flex items-center gap-2"><input type="checkbox" name="permissions[]" value="{{ $p->id }}" class="checkbox" @checked($role->name === 'super_admin' || $role->permissions->contains($p)) @disabled($role->name === 'super_admin' || ! auth()->user()->isSuperAdmin())> <span class="font-mono text-xs">{{ $p->name }}</span></label>
                @endforeach
            </div>
            @if ($role->name !== 'super_admin' && auth()->user()->isSuperAdmin())<div class="flex justify-end border-t border-slate-100 px-6 py-3"><button class="btn-secondary btn-sm">Save permissions</button></div>@endif
        </form>
    @endforeach
</div>
@endsection
