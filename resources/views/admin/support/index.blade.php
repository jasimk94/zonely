@extends('layouts.admin')
@section('title', 'Support')
@section('content')
<x-page-header title="Support tickets" eyebrow="Trust & support" />
<div class="card">
    <form method="GET" class="flex gap-3 border-b border-slate-100 p-4"><select name="status" class="input sm:w-56" aria-label="Status"><option value="">Open (not closed)</option>@foreach (['open', 'awaiting_staff', 'awaiting_customer', 'closed'] as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select><button class="btn-secondary">Filter</button></form>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Subject</th><th>Customer</th><th>Category</th><th>Priority</th><th>Assignee</th><th>Status</th><th>Updated</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($tickets as $t)
            <tr><td data-label="Subject"><a href="{{ route('admin.support.show', $t) }}" class="font-medium">{{ \Illuminate\Support\Str::limit($t->subject, 60) }}</a></td><td data-label="Customer" class="text-xs">{{ $t->user->email }}</td><td data-label="Category">{{ $t->category }}</td><td data-label="Priority">{{ $t->priority }}</td><td data-label="Assignee" class="text-xs">{{ $t->assignee?->name ?? '—' }}</td><td data-label="Status"><x-badge :status="$t->status" /></td><td data-label="Updated" class="text-xs">{{ ($t->last_reply_at ?? $t->created_at)->diffForHumans() }}</td></tr>
        @empty
            <tr><td colspan="7"><x-empty title="No tickets" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $tickets->links() }}</div>
</div>
@endsection
