@extends('layouts.app')
@section('title', 'Sessions & devices')
@section('content')
<x-page-header title="Sessions & devices" eyebrow="Account" subtitle="Where you're signed in." />
<div class="card max-w-3xl">
    <ul class="divide-y divide-slate-100">
        @forelse ($sessions as $s)
            <li class="flex items-center justify-between gap-4 px-6 py-4 text-sm">
                <div><p class="font-medium text-slate-900">{{ $s->agent }} @if ($s->current)<span class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-xs text-emerald-700">This device</span>@endif</p><p class="text-xs text-slate-500">{{ $s->ip }} · active {{ $s->last_active->diffForHumans() }}</p></div>
                @unless ($s->current)<form method="POST" action="{{ route('dashboard.account.sessions.destroy', $s->id) }}">@csrf @method('DELETE')<button class="btn-ghost btn-sm">Sign out</button></form>@endunless
            </li>
        @empty
            <li class="px-6 py-5 text-sm text-slate-500">No active sessions.</li>
        @endforelse
    </ul>
    <form method="POST" action="{{ route('dashboard.account.sessions.others') }}" class="flex flex-col gap-3 border-t border-slate-100 p-6 sm:flex-row sm:items-end">
        @csrf
        <x-field name="password" label="Password" type="password" required class="sm:flex-1" autocomplete="current-password" />
        <button class="btn-secondary">Sign out all other sessions</button>
    </form>
</div>
@if ($tokens->isNotEmpty())
    <p class="mt-6 text-sm text-slate-500">You also have {{ $tokens->count() }} API token(s). <a href="{{ route('dashboard.account.tokens') }}">Manage tokens</a></p>
@endif
@endsection
