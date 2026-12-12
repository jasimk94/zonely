@extends('layouts.public')
@section('title', $message->subject ?: 'Message')
@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    @include('partials.message', ['back' => route('temp-mail.inbox', $token), 'bodyUrl' => route('temp-mail.message.body', [$token, $message->public_id])])
</div>
@endsection
