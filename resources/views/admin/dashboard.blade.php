@extends('layouts.admin')
@section('title', 'Admin')
@section('content')
<x-page-header title="Service health" eyebrow="Admin" />
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-stat label="Customers" :value="number_format($stats['customers'])" :href="route('admin.customers')" />
    <x-stat label="Active subscriptions" :value="number_format($stats['active_subscriptions'])" />
    <x-stat label="Revenue (30 days)" :value="number_format((float) $stats['revenue_30d'], 2)" hint="Verified payments only" />
    <x-stat label="Domains" :value="$stats['domains']" :href="route('admin.domains')" />
    <x-stat label="Subdomains" :value="number_format($stats['subdomains'])" />
    <x-stat label="Mailboxes" :value="number_format($stats['mailboxes'])" />
    <x-stat label="Live temp inboxes" :value="number_format($stats['temp_inboxes'])" />
</div>
<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Needs attention</h2></div>
        <ul class="divide-y divide-slate-100 text-sm">
            @foreach ([
                'failed_subdomains' => ['Failed subdomain provisioning', route('admin.dns')],
                'failed_mailboxes' => ['Failed mailbox operations', null],
                'payment_mismatches' => ['Payment mismatches', route('admin.payments', ['status' => 'mismatch'])],
                'pending_payments' => ['Payments pending > 30 min', route('admin.payments', ['status' => 'pending'])],
                'past_due' => ['Past-due / grace subscriptions', route('admin.subscriptions', ['status' => 'past_due'])],
                'open_abuse' => ['Open abuse reports', route('admin.abuse')],
                'open_tickets' => ['Tickets awaiting staff', route('admin.support')],
                'invalid_connections' => ['Invalid Cloudflare connections', route('admin.cloudflare')],
            ] as $k => [$label, $href])
                <li class="flex items-center justify-between px-5 py-3"><span class="text-slate-600">@if ($href)<a href="{{ $href }}" class="text-slate-700">{{ $label }}</a>@else{{ $label }}@endif</span><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $attention[$k] ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-500' }}">{{ $attention[$k] }}</span></li>
            @endforeach
        </ul>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">System</h2></div>
        <ul class="divide-y divide-slate-100 text-sm">
            @foreach ($health as $label => $state)
                <li class="flex items-center justify-between px-5 py-3"><span class="text-slate-600">{{ $label }}</span><x-badge :status="['ok' => 'ok', 'degraded' => 'pending', 'down' => 'failed'][$state] ?? 'unknown'">{{ $state }}</x-badge></li>
            @endforeach
        </ul>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Recent admin activity</h2><a href="{{ route('admin.audit') }}" class="text-sm">Audit trail</a></div>
        <ul class="divide-y divide-slate-100">
            @foreach ($activity as $a)
                <li class="px-5 py-2.5 text-sm"><p class="truncate text-slate-700"><span class="font-mono text-xs">{{ $a->action }}</span></p><p class="text-xs text-slate-500">{{ $a->actor?->name ?? 'system' }} · {{ $a->created_at->diffForHumans() }}</p></li>
            @endforeach
        </ul>
    </div>
</div>
@endsection
