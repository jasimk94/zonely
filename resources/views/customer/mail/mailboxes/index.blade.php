@extends('layouts.app')
@section('title', 'Mailboxes')
@section('content')
<x-page-header title="Mailboxes" eyebrow="Mail" subtitle="Custom mailboxes and forwarding addresses hosted by the platform's mail provider.">
    <x-slot:actions><a href="{{ route('dashboard.mail.mailboxes.create') }}" class="btn-primary">New mailbox</a></x-slot:actions>
</x-page-header>
<div class="card">
    <form method="GET" class="flex gap-3 border-b border-slate-100 p-4"><input name="q" value="{{ request('q') }}" class="input flex-1" placeholder="Search addresses…" aria-label="Search"><button class="btn-secondary">Search</button></form>
    @if ($mailboxes->isEmpty())
        <x-empty title="No mailboxes" text="Create a mailbox on a domain where mailbox service is enabled."><a href="{{ route('dashboard.mail.mailboxes.create') }}" class="btn-primary btn-sm">New mailbox</a></x-empty>
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Address</th><th>Type</th><th>Storage</th><th>Status</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($mailboxes as $m)
                <tr>
                    <td data-label="Address"><a href="{{ route('dashboard.mail.mailboxes.show', $m) }}" class="font-mono font-medium">{{ $m->address }}</a></td>
                    <td data-label="Type">{{ $m->type === 'forwarding' ? 'Forward → '.$m->forward_to : 'Mailbox' }}</td>
                    <td data-label="Storage">{{ $m->type === 'mailbox' ? $m->used_mb.' / '.$m->quota_mb.' MB' : '—' }}</td>
                    <td data-label="Status"><x-badge :status="$m->status" /></td>
                    <td class="text-right"><a href="{{ route('dashboard.mail.mailboxes.show', $m) }}" class="btn-ghost btn-sm">Manage</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $mailboxes->links() }}</div>
    @endif
</div>
@endsection
