@extends('layouts.admin')
@section('title', $ticket->subject)
@section('content')
<x-page-header :title="$ticket->subject" :subtitle="$ticket->user->email.' · '.$ticket->category.' · opened '.$ticket->created_at->toFormattedDateString()" eyebrow="Ticket" />
<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        @include('partials.ticket-thread')
        <form method="POST" action="{{ route('admin.support.reply', $ticket) }}" class="card mt-6 p-4">@csrf<textarea name="body" rows="4" class="input" placeholder="Reply to customer…" required aria-label="Reply"></textarea><div class="mt-3 flex justify-end"><button class="btn-primary">Send reply</button></div></form>
    </div>
    <form method="POST" action="{{ route('admin.support.update', $ticket) }}" class="card card-body space-y-3 self-start">
        @csrf @method('PUT')
        <h2 class="card-title">Ticket</h2>
        <div><label class="label" for="status">Status</label><select id="status" name="status" class="input">@foreach (['open', 'awaiting_staff', 'awaiting_customer', 'closed'] as $s)<option @selected($ticket->status === $s)>{{ $s }}</option>@endforeach</select></div>
        <div><label class="label" for="priority">Priority</label><select id="priority" name="priority" class="input">@foreach (['low', 'normal', 'high'] as $s)<option @selected($ticket->priority === $s)>{{ $s }}</option>@endforeach</select></div>
        <div><label class="label" for="assigned_to">Assignee</label><select id="assigned_to" name="assigned_to" class="input"><option value="">—</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected($ticket->assigned_to === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <button class="btn-primary w-full">Save</button>
        <a href="{{ route('admin.customers.show', $ticket->user) }}" class="btn-ghost btn-sm w-full">Open customer</a>
    </form>
</div>
@endsection
