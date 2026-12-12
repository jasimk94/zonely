@extends('layouts.public')
@section('title', 'Temporary inbox')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    @include('partials.inbox', ['pollUrl' => route('temp-mail.messages', $token), 'messageBase' => url('/temp-mail/inbox/'.$token.'/messages')])
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-slate-500">Bookmark this page to come back. Anyone with the link can read this inbox.</p>
        <form method="POST" action="{{ route('temp-mail.destroy', $token) }}" data-confirm="Delete this inbox and all its messages?">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-rose-600">Delete inbox</button></form>
    </div>
    <p class="mt-6 text-center text-sm text-slate-500"><a href="{{ route('register') }}">Create an account</a> for longer-lived inboxes and custom addresses.</p>
</div>
@endsection
