@extends('layouts.app')
@section('title', 'Mail')
@section('content')
<x-page-header title="Mail" eyebrow="Mail" subtitle="Temporary inboxes and custom mailboxes. Only domains with mail service enabled are offered here.">
    <x-slot:actions><a href="{{ route('dashboard.mail.temp.create') }}" class="btn-primary">New temp inbox</a><a href="{{ route('dashboard.mail.mailboxes.create') }}" class="btn-secondary">New mailbox</a></x-slot:actions>
</x-page-header>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-stat label="Active temp inboxes" :value="$tempCount.' / '.($tempLimit ?? '∞')" :hint="'Lifetime: '.$lifetime.'h'" />
    <x-stat label="Mailboxes" :value="$mailboxCount.' / '.($mailboxLimit ?? '∞')" />
    <x-stat label="Storage per mailbox" :value="$storage.' MB'" />
    <x-stat label="Mail domains available" :value="$domains->count()" :href="route('dashboard.mail.domains')" />
</div>

@if ($domains->isEmpty())
    <div class="card mt-6"><x-empty title="No mail domains available" text="Mail service isn't enabled on any domain available to your plan right now." /></div>
@endif

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Temporary inboxes</h2><a href="{{ route('dashboard.mail.temp') }}" class="text-sm">All</a></div>
        @forelse ($recentInboxes as $i)
            <a href="{{ route('dashboard.mail.temp.show', $i) }}" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm no-underline last:border-0 hover:bg-slate-50">
                <span class="min-w-0"><span class="block truncate font-mono text-slate-800">{{ $i->address }}</span><span class="text-xs text-slate-500">{{ $i->messages_count }} message(s) · {{ $i->isLive() ? 'expires '.$i->expires_at->diffForHumans() : 'expired' }}</span></span>
                <x-badge :status="$i->isLive() ? 'active' : 'expired'" />
            </a>
        @empty
            <x-empty title="No temporary inboxes" />
        @endforelse
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Mailboxes</h2><a href="{{ route('dashboard.mail.mailboxes') }}" class="text-sm">All</a></div>
        @forelse ($recentMailboxes as $m)
            <a href="{{ route('dashboard.mail.mailboxes.show', $m) }}" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm no-underline last:border-0 hover:bg-slate-50"><span class="truncate font-mono text-slate-800">{{ $m->address }}</span><x-badge :status="$m->status" /></a>
        @empty
            <x-empty title="No mailboxes" />
        @endforelse
    </div>
</div>
@endsection
