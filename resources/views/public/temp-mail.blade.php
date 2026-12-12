@extends('layouts.public')
@section('title', 'Temporary mail')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
    <div class="text-center">
        <h1 class="text-4xl font-semibold tracking-tight text-slate-900">Temporary email</h1>
        <p class="mt-3 text-slate-600">A disposable, receive-only inbox that deletes itself. @guest Guest inboxes last {{ config('platform.temp_mail.guest_lifetime_hours') }} hour(s). @endguest</p>
    </div>

    @if (! auth()->check() && ! $guestEnabled)
        <div class="card card-body mt-10 text-center"><p class="text-slate-600">Sign in to create a temporary inbox.</p><a href="{{ route('login') }}" class="btn-primary mt-4">Log in</a></div>
    @elseif ($domains->isEmpty())
        <div class="card mt-10"><x-empty title="No temporary-mail domains available" text="Temporary mail is not enabled on any domain right now. Please check back later." /></div>
    @else
        <form method="POST" action="{{ route('temp-mail.create') }}" class="card card-body mt-10 space-y-4">
            @csrf
            <div class="flex flex-col gap-3 sm:flex-row">
                @auth
                    <input name="local_part" class="input sm:flex-1" placeholder="random (or type a name)" value="{{ old('local_part') }}" maxlength="64">
                @endauth
                <select name="domain" class="input sm:w-64" required>
                    @foreach ($domains as $d)<option value="{{ $d->public_id }}">@ {{ $d->displayName() }}</option>@endforeach
                </select>
                <button class="btn-primary">Generate address</button>
            </div>
            <label class="flex items-start gap-2 text-sm text-slate-600"><input type="checkbox" name="accept_aup" value="1" class="checkbox mt-0.5" required> I will not use this address to bypass identity checks or anti-abuse controls (<a href="{{ route('public.legal', 'acceptable-use') }}" target="_blank">Acceptable Use Policy</a>).</label>
        </form>
    @endif

    @if ($inboxes->isNotEmpty())
        <div class="card mt-8">
            <div class="card-header"><h2 class="card-title">Your inboxes in this browser</h2></div>
            <ul class="divide-y divide-slate-100">
                @foreach ($inboxes as $i)
                    <li class="flex items-center justify-between gap-3 px-5 py-3"><a href="{{ route('temp-mail.inbox', $i->access_token) }}" class="font-mono text-sm">{{ $i->address }}</a><span class="text-xs text-slate-500">expires {{ $i->expires_at->diffForHumans() }}</span></li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-10 grid gap-4 text-sm text-slate-600 sm:grid-cols-3">
        <div class="card card-body"><p class="font-medium text-slate-900">Receive-only</p><p class="mt-1">No sending. Attachments are blocked for safety.</p></div>
        <div class="card card-body"><p class="font-medium text-slate-900">Self-destructing</p><p class="mt-1">Messages and inbox are deleted after expiry.</p></div>
        <div class="card card-body"><p class="font-medium text-slate-900">Not universal</p><p class="mt-1">Some websites block disposable addresses.</p></div>
    </div>
</div>
@endsection
