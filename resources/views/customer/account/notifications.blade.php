@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
<x-page-header title="Notifications" eyebrow="Account">
    <x-slot:actions><form method="POST" action="{{ route('dashboard.account.notifications.read') }}">@csrf<button class="btn-secondary">Mark all read</button></form></x-slot:actions>
</x-page-header>
<div class="card max-w-3xl">
    <ul class="divide-y divide-slate-100">
        @forelse ($notifications as $n)
            <li class="flex gap-3 px-6 py-4 {{ $n->read_at ? '' : 'bg-brand/5' }}">
                <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-slate-200' : 'bg-brand' }}"></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-slate-900">{{ $n->data['title'] ?? 'Notification' }}</p>
                    <p class="mt-0.5 text-sm text-slate-600">{{ $n->data['body'] ?? '' }}</p>
                    <p class="mt-1 text-xs text-slate-400">{{ $n->created_at->diffForHumans() }}</p>
                </div>
            </li>
        @empty
            <li><x-empty title="You're all caught up" /></li>
        @endforelse
    </ul>
    <div class="p-4">{{ $notifications->links() }}</div>
</div>
@endsection
