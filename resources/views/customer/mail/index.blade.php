@extends('layouts.app')
@section('title', 'My Mail')
@section('content')
<x-page-header title="My Mail" eyebrow="Mail" subtitle="Your email accounts. Manage Mail opens your inbox in the mail app.">
    <x-slot:actions><a href="{{ route('webmail.login') }}" target="_blank" rel="noopener" class="btn-secondary">Login to Mail</a><a href="{{ route('dashboard.mail.create') }}" class="btn-primary">Create Mail</a></x-slot:actions>
</x-page-header>

<div class="card mb-6 card-body"><x-usage label="Email accounts used" :used="$used" :limit="$limit" /></div>

<div class="card">
    <form method="GET" class="flex gap-3 border-b border-slate-100 p-4">
        <input name="q" value="{{ request('q') }}" class="input flex-1" placeholder="Search email addresses…" aria-label="Search">
        <button class="btn-secondary">Search</button>
    </form>
    @if ($accounts->isEmpty())
        <x-empty title="No email accounts yet" text="Create a professional email address on one of our domains."><a href="{{ route('dashboard.mail.create') }}" class="btn-primary btn-sm">Create Mail</a></x-empty>
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Email address</th><th>Type</th><th>Status</th><th>Storage</th><th>Expires</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($accounts as $m)
                <tr>
                    <td data-label="Email address"><a href="{{ route('dashboard.mail.show', $m) }}" class="font-mono font-medium">{{ $m->address }}</a>@if ($m->display_name)<span class="block text-xs text-slate-500">{{ $m->display_name }}</span>@endif</td>
                    <td data-label="Type" class="text-sm">{{ $m->type === 'forwarding' ? 'Forwarding → '.$m->forward_to : 'Mailbox' }}</td>
                    <td data-label="Status"><x-badge :status="$m->status" /></td>
                    <td data-label="Storage" class="text-xs text-slate-500">{{ $m->type === 'mailbox' ? $m->used_mb.' / '.($m->quota_mb ?: '∞').' MB' : '—' }}</td>
                    <td data-label="Expires" class="text-sm text-slate-600">{{ $m->expires_at?->toFormattedDateString() ?? '—' }}</td>
                    <td class="text-right">
                        <div class="flex justify-end gap-2">
                            @if ($m->canSignIn())<a href="{{ route('dashboard.mail.open', $m) }}" target="_blank" rel="noopener" class="btn-primary btn-sm">Manage Mail</a>@endif
                            <a href="{{ route('dashboard.mail.show', $m) }}" class="btn-secondary btn-sm">Account</a>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $accounts->links() }}</div>
    @endif
</div>
@endsection
