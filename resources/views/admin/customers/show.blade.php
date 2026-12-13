@extends('layouts.admin')
@section('title', $user->name)
@section('content')
@php $canManage = auth()->user()->hasPermission('customers.manage'); @endphp
<x-page-header :title="$user->name" :subtitle="$user->email.' · '.str_replace('_', ' ', $user->role).' · joined '.$user->created_at->toFormattedDateString()" eyebrow="People">
    <x-slot:actions><x-badge :status="$user->status" /></x-slot:actions>
</x-page-header>
@if ($user->status === 'suspended')<div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Suspended {{ $user->suspended_at?->toDayDateTimeString() }}: {{ $user->suspension_reason }}</div>@endif
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Domains ({{ $subdomains->count() }})</h2></div>
            <div class="table-wrap"><table class="table" data-stack><tbody class="divide-y divide-slate-100">
                @forelse ($subdomains as $s)
                    <tr><td data-label="Subdomain" class="font-mono">{{ $s->fqdn }}</td><td data-label="Target" class="font-mono text-xs">{{ $s->record_type }} {{ \Illuminate\Support\Str::limit($s->target, 30) }}</td><td data-label="Status"><x-badge :status="$s->status" /></td>
                    <td class="text-right whitespace-nowrap">@if ($canManage)
                        @if ($s->status === 'active')<form method="POST" action="{{ route('admin.subdomains.action', [$s, 'suspend']) }}" class="inline" data-confirm="Suspend {{ $s->fqdn }}?">@csrf<input type="hidden" name="reason" value="policy review"><button class="btn-ghost btn-sm">Suspend</button></form>@endif
                        @if ($s->status === 'suspended')<form method="POST" action="{{ route('admin.subdomains.action', [$s, 'resume']) }}" class="inline">@csrf<button class="btn-ghost btn-sm">Resume</button></form>@endif
                        @if (! in_array($s->status, ['deleting', 'deleted']))<form method="POST" action="{{ route('admin.subdomains.action', [$s, 'delete']) }}" class="inline" data-confirm="Delete {{ $s->fqdn }} and its DNS?">@csrf<button class="btn-ghost btn-sm text-rose-600">Delete</button></form>@endif
                    @endif</td></tr>
                @empty
                    <tr><td class="text-slate-500">None</td></tr>
                @endforelse
            </tbody></table></div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Email accounts ({{ $mailboxes->count() }})</h2></div>
            <div class="table-wrap"><table class="table" data-stack><tbody class="divide-y divide-slate-100">
                @forelse ($mailboxes as $m)
                    <tr><td data-label="Address" class="font-mono">{{ $m->address }}</td><td data-label="Type">{{ $m->type }}</td><td data-label="Status"><x-badge :status="$m->status" /></td>
                    <td class="text-right whitespace-nowrap">@if ($canManage)
                        @if ($m->status === 'active')<form method="POST" action="{{ route('admin.mailboxes.action', [$m, 'suspend']) }}" class="inline">@csrf<button class="btn-ghost btn-sm">Suspend</button></form>@endif
                        @if ($m->status === 'suspended')<form method="POST" action="{{ route('admin.mailboxes.action', [$m, 'resume']) }}" class="inline">@csrf<button class="btn-ghost btn-sm">Resume</button></form>@endif
                        <form method="POST" action="{{ route('admin.mailboxes.action', [$m, 'delete']) }}" class="inline" data-confirm="Delete {{ $m->address }}?">@csrf<button class="btn-ghost btn-sm text-rose-600">Delete</button></form>
                    @endif</td></tr>
                @empty
                    <tr><td class="text-slate-500">None</td></tr>
                @endforelse
            </tbody></table></div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Subscriptions & invoices</h2></div>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($subscriptions as $s)<li class="flex justify-between px-5 py-3"><span>{{ $s->plan->name }} · {{ $s->interval }} · {{ $s->current_period_start?->toDateString() }} – {{ $s->current_period_end?->toDateString() ?? '∞' }}</span><x-badge :status="$s->status" /></li>@endforeach
                @foreach ($invoices as $i)<li class="flex justify-between px-5 py-3"><a href="{{ route('admin.invoices.show', $i) }}" class="font-mono">{{ $i->number }}</a><span>{{ $i->currency }} {{ number_format((float) $i->total, 2) }} <x-badge :status="$i->status" /></span></li>@endforeach
            </ul>
        </div>
    </div>
    @if ($canManage)
    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.customers.update', $user) }}" class="card card-body space-y-3">
            @csrf @method('PUT')
            <h2 class="card-title">Account</h2>
            <x-field name="name" label="Name" :value="$user->name" required />
            <div><label class="label" for="role">Role</label><select id="role" name="role" class="input">@foreach ($roles as $r)<option @selected($user->role === $r)>{{ $r }}</option>@endforeach</select></div>
            <div><label class="label" for="tenant_id">Tenant</label><select id="tenant_id" name="tenant_id" class="input"><option value="">—</option>@foreach ($tenants as $t)<option value="{{ $t->id }}" @selected($user->tenant_id === $t->id)>{{ $t->name }}</option>@endforeach</select></div>
            <button class="btn-primary w-full">Save</button>
        </form>
        <div class="card card-body space-y-3">
            <div class="flex items-baseline justify-between"><h2 class="card-title">Balance</h2><span class="text-lg font-semibold text-slate-900">BDT {{ number_format((float) $user->balance, 2) }}</span></div>
            @can('perm', 'billing.manage')
            <form method="POST" action="{{ route('admin.customers.wallet', $user) }}" class="space-y-2" data-confirm="Change this customer's balance? This is recorded in the ledger and audit log.">
                @csrf
                <div class="grid grid-cols-2 gap-2">
                    <select name="direction" class="input" aria-label="Direction"><option value="credit">Add credit</option><option value="debit">Deduct</option></select>
                    <input name="amount" type="number" step="0.01" min="0.01" class="input" placeholder="Amount" aria-label="Amount" required>
                </div>
                <input name="reason" class="input" maxlength="255" placeholder="Reason (kept in the ledger)" required>
                @error('amount')<p class="error">{{ $message }}</p>@enderror
                <button class="btn-secondary w-full">Apply adjustment</button>
            </form>
            @endcan
            @if ($walletTransactions->isNotEmpty())
                <ul class="divide-y divide-slate-100 text-xs">
                    @foreach ($walletTransactions as $t)
                        <li class="flex items-center justify-between gap-2 py-1.5"><span class="min-w-0 truncate text-slate-600" title="{{ $t->description }}">{{ $t->created_at->format('M j') }} · {{ $t->description }}</span>
                            <span class="shrink-0 font-medium {{ $t->isCredit() ? 'text-emerald-700' : 'text-slate-800' }}">{{ $t->isCredit() ? '+' : '' }}{{ number_format((float) $t->amount, 2) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>
        <form method="POST" action="{{ route('admin.customers.plan', $user) }}" class="card card-body space-y-3">
            @csrf
            <h2 class="card-title">Assign plan</h2>
            <select name="plan_id" class="input" aria-label="Plan">@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            <select name="interval" class="input" aria-label="Interval"><option value="monthly">Monthly</option><option value="yearly">Yearly</option><option value="free">Free</option></select>
            <p class="text-xs text-slate-500">Creates a zero-value manual order; recorded in the audit log.</p>
            <button class="btn-secondary w-full" data-confirm="Assign this plan without payment?">Assign</button>
        </form>
        <div class="card card-body space-y-3">
            <h2 class="card-title">Status</h2>
            @if ($user->status === 'suspended')
                <form method="POST" action="{{ route('admin.customers.reactivate', $user) }}">@csrf<button class="btn-secondary w-full">Reactivate account</button></form>
            @else
                <form method="POST" action="{{ route('admin.customers.suspend', $user) }}" class="space-y-2" data-confirm="Suspend this account? Sessions and API tokens are revoked; resources are kept.">@csrf<input name="reason" class="input" placeholder="Reason (shown to the user)" required><button class="btn-danger w-full">Suspend account</button></form>
            @endif
            <p class="text-xs text-slate-500">Last login: {{ $user->last_login_at?->toDayDateTimeString() ?? 'never' }} {{ $user->last_login_ip ? '· '.$user->last_login_ip : '' }} · 2FA {{ $user->two_factor_confirmed_at ? 'on' : 'off' }}</p>
        </div>
    </div>
    @endif
</div>
@endsection
