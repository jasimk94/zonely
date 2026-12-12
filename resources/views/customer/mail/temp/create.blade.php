@extends('layouts.app')
@section('title', 'New temporary inbox')
@section('content')
<x-page-header title="New temporary inbox" eyebrow="Mail" />
@if ($domains->isEmpty())
    <div class="card"><x-empty title="Temporary mail unavailable" text="No domain currently offers temporary inboxes for your plan, or you've reached your active inbox limit."><a href="{{ route('dashboard.billing.plans') }}" class="btn-secondary btn-sm">View plans</a></x-empty></div>
@else
<form method="POST" action="{{ route('dashboard.mail.temp.store') }}" class="card max-w-2xl">
    @csrf
    <div class="card-body space-y-4">
        <div>
            <label class="label" for="local_part">Address</label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input id="local_part" name="local_part" class="input font-mono sm:flex-1" value="{{ old('local_part') }}" placeholder="leave empty for a random name" maxlength="64">
                <select name="domain" class="input font-mono sm:w-64" aria-label="Domain">@foreach ($domains as $d)<option value="{{ $d->public_id }}" @selected(old('domain', request('domain')) === $d->public_id)>@ {{ $d->displayName() }}</option>@endforeach</select>
            </div>
            @error('local_part')<p class="error">{{ $message }}</p>@enderror @error('domain')<p class="error">{{ $message }}</p>@enderror
        </div>
        <p class="text-sm text-slate-500">Temporary inboxes are receive-only and are deleted with their messages when they expire. Some websites reject disposable addresses.</p>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('dashboard.mail.temp') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Create inbox</button></div>
</form>
@endif
@endsection
