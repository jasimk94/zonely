@extends('layouts.admin')
@section('title', 'Plans')
@section('content')
<x-page-header title="Plans & limits" eyebrow="Billing" subtitle="Entitlements are enforced on the server for every action.">
    <x-slot:actions><a href="{{ route('admin.plans.create') }}" class="btn-primary">New plan</a></x-slot:actions>
</x-page-header>
<div class="card"><div class="table-wrap"><table class="table" data-stack>
    <thead><tr><th>Plan</th><th>Monthly</th><th>Yearly</th><th>Subdomains</th><th>Temp inboxes</th><th>Mailboxes</th><th>Flags</th><th></th></tr></thead>
    <tbody class="divide-y divide-slate-100">
    @foreach ($plans as $p)
        @php $lim = fn ($k) => ($v = $p->feature($k)) === null ? '∞' : $v; @endphp
        <tr>
            <td data-label="Plan"><span class="font-medium">{{ $p->name }}</span> <span class="text-xs text-slate-500">{{ $p->slug }}</span></td>
            <td data-label="Monthly">{{ $p->is_free ? 'Free' : $p->currency.' '.number_format((float) $p->price_monthly, 2) }}</td>
            <td data-label="Yearly">{{ $p->is_free ? '—' : $p->currency.' '.number_format((float) $p->price_yearly, 2) }}</td>
            <td data-label="Subdomains">{{ $p->feature('subdomain.enabled') ? $lim('subdomain.max') : 'off' }}</td>
            <td data-label="Temp inboxes">{{ $lim('temp_mail.max') }}</td>
            <td data-label="Mailboxes">{{ $lim('mailbox.max') }}</td>
            <td data-label="Flags" class="text-xs">@if ($p->is_default)<span class="rounded bg-brand/10 px-1.5 text-brand">default</span>@endif @unless ($p->is_active)<span class="rounded bg-slate-100 px-1.5">inactive</span>@endunless @unless ($p->is_public)<span class="rounded bg-slate-100 px-1.5">hidden</span>@endunless</td>
            <td class="text-right"><a href="{{ route('admin.plans.edit', $p) }}" class="btn-ghost btn-sm">Edit</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div></div>
@endsection
