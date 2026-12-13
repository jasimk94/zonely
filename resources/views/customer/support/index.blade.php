@extends('layouts.app')
@section('title', 'Support')
@section('content')
<x-page-header title="Support tickets" eyebrow="Account"><x-slot:actions><a href="{{ route('dashboard.support.create') }}" class="btn-primary">New ticket</a></x-slot:actions></x-page-header>
<div class="card">
    @if ($tickets->isEmpty())
        <x-empty title="No tickets" text="Need help with a domain, mailbox or payment? Open a ticket."><a href="{{ route('dashboard.support.create') }}" class="btn-primary btn-sm">New ticket</a></x-empty>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($tickets as $t)
                <li><a href="{{ route('dashboard.support.show', $t) }}" class="flex items-center justify-between gap-3 px-5 py-4 no-underline hover:bg-slate-50">
                    <span class="min-w-0"><span class="block truncate text-sm font-medium text-slate-900">{{ $t->subject }}</span><span class="text-xs text-slate-500">{{ $t->category === 'subdomain' ? 'Domain' : ucfirst($t->category) }} · updated {{ ($t->last_reply_at ?? $t->created_at)->diffForHumans() }}</span></span>
                    <x-badge :status="$t->status" />
                </a></li>
            @endforeach
        </ul>
        <div class="p-4">{{ $tickets->links() }}</div>
    @endif
</div>
@endsection
