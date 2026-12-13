@extends('layouts.app')
@section('title', $ticket->subject)
@section('content')
<x-page-header :title="$ticket->subject" :subtitle="($ticket->category === 'subdomain' ? 'Domain' : ucfirst($ticket->category)).' · opened '.$ticket->created_at->toFormattedDateString()">
    <x-slot:actions><x-badge :status="$ticket->status" />@if ($ticket->status !== 'closed')<form method="POST" action="{{ route('dashboard.support.close', $ticket) }}">@csrf<button class="btn-secondary btn-sm">Close ticket</button></form>@endif</x-slot:actions>
</x-page-header>
<div class="max-w-3xl">
    @include('partials.ticket-thread')
    <form method="POST" action="{{ route('dashboard.support.reply', $ticket) }}" class="card mt-6 p-4">
        @csrf
        <label class="sr-only" for="body">Reply</label>
        <textarea id="body" name="body" rows="4" class="input" placeholder="{{ $ticket->status === 'closed' ? 'Replying reopens this ticket' : 'Write a reply…' }}" required></textarea>
        <div class="mt-3 flex justify-end"><button class="btn-primary">Send reply</button></div>
    </form>
</div>
@endsection
