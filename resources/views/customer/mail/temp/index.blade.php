@extends('layouts.app')
@section('title', 'Temporary inboxes')
@section('content')
<x-page-header title="Temporary inboxes" eyebrow="Mail" subtitle="Receive-only addresses that expire automatically.">
    <x-slot:actions><a href="{{ route('dashboard.mail.temp.create') }}" class="btn-primary">New temp inbox</a></x-slot:actions>
</x-page-header>
<div class="card">
    @if ($inboxes->isEmpty())
        <x-empty title="No temporary inboxes" text="Create one to receive verification emails or one-off messages."><a href="{{ route('dashboard.mail.temp.create') }}" class="btn-primary btn-sm">Create inbox</a></x-empty>
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Address</th><th>Messages</th><th>Status</th><th>Expires</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($inboxes as $i)
                <tr>
                    <td data-label="Address"><a href="{{ route('dashboard.mail.temp.show', $i) }}" class="font-mono font-medium">{{ $i->address }}</a></td>
                    <td data-label="Messages">{{ $i->messages_count }}</td>
                    <td data-label="Status"><x-badge :status="$i->isLive() ? 'active' : ($i->status === 'active' ? 'expired' : $i->status)" /></td>
                    <td data-label="Expires" class="text-xs text-slate-500">{{ $i->expires_at->diffForHumans() }}</td>
                    <td class="text-right"><a href="{{ route('dashboard.mail.temp.show', $i) }}" class="btn-ghost btn-sm">Open</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="p-4">{{ $inboxes->links() }}</div>
    @endif
</div>
@endsection
