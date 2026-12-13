@extends('layouts.admin')
@section('title', 'Temporary mail')
@section('content')
<x-page-header title="Temporary mail policy" eyebrow="Mail" subtitle="Limits apply globally. Per-plan lifetime and inbox counts are set on plans." />
<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.temp-mail.update') }}" class="card lg:col-span-2">
        @csrf @method('PUT')
        <div class="card-header"><h2 class="card-title">Policy</h2></div>
        <div class="grid gap-4 p-6 sm:grid-cols-3">
            <label class="flex items-center gap-2 text-sm sm:col-span-3"><input type="hidden" name="guest_enabled" value="0"><input type="checkbox" name="guest_enabled" value="1" class="checkbox" @checked($policy['guest_enabled'])> Allow guests (no account) to create inboxes</label>
            @foreach (['guest_lifetime_hours' => 'Guest inbox lifetime (h)', 'guest_max_per_ip' => 'Guest inboxes per IP', 'create_per_ip_per_hour' => 'Creates per IP / hour', 'create_per_account_per_hour' => 'Creates per account / hour', 'create_per_domain_per_minute' => 'Creates per domain / minute', 'max_message_bytes' => 'Max message size (bytes)', 'message_retention_hours' => 'Message retention (h)', 'purge_expired_after_days' => 'Delete expired inboxes after (days)'] as $k => $l)
                <x-field :name="$k" :label="$l" type="number" :value="$policy[$k] ?? ''" required />
            @endforeach
        </div>
        <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Save policy</button></div>
    </form>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Blocked names</h2></div>
        <form method="POST" action="{{ route('admin.temp-mail.terms') }}" class="flex gap-2 p-4">@csrf<input name="term" class="input" placeholder="term" required aria-label="Term"><select name="scope" class="input w-28" aria-label="Scope"><option value="all">all</option><option value="subdomain">subdomain</option><option value="mail">mail</option></select><button class="btn-secondary">Add</button></form>
        <ul class="max-h-80 divide-y divide-slate-100 overflow-y-auto text-sm">
            @forelse ($terms as $t)<li class="flex items-center justify-between px-4 py-2"><span class="font-mono">{{ $t->term }} <span class="text-xs text-slate-400">{{ $t->scope }}</span></span><form method="POST" action="{{ route('admin.temp-mail.terms.destroy', $t) }}">@csrf @method('DELETE')<button class="btn-ghost btn-sm">Remove</button></form></li>@empty<li class="px-4 py-3 text-slate-500">None</li>@endforelse
        </ul>
    </div>
</div>
<div class="card mt-6">
    <div class="card-header"><h2 class="card-title">Inboxes</h2><form method="GET" class="flex gap-2"><input name="q" value="{{ request('q') }}" class="input" placeholder="Address…" aria-label="Search"><button class="btn-secondary btn-sm">Search</button></form></div>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Address</th><th>Owner</th><th>Messages</th><th>Created IP</th><th>Expires</th><th>Status</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($inboxes as $i)
            <tr><td data-label="Address" class="font-mono text-xs">{{ $i->address }}</td><td data-label="Owner" class="text-xs">{{ $i->user?->email ?? 'guest' }}</td><td data-label="Messages">{{ $i->messages_count }}</td><td data-label="IP" class="text-xs">{{ $i->created_ip }}</td><td data-label="Expires" class="text-xs">{{ $i->expires_at->diffForHumans() }}</td><td data-label="Status"><x-badge :status="$i->isLive() ? 'active' : ($i->status === 'active' ? 'expired' : $i->status)" /></td>
            <td class="text-right">@if ($i->status !== 'blocked')<form method="POST" action="{{ route('admin.temp-inboxes.block', $i) }}" data-confirm="Block this inbox and delete its messages?">@csrf<button class="btn-ghost btn-sm text-rose-600">Block</button></form>@endif</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="p-4">{{ $inboxes->links() }}</div>
</div>
@endsection
