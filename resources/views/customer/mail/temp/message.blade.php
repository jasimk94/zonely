@extends('layouts.app')
@section('title', $message->subject ?: 'Message')
@section('content')
@include('partials.message', ['back' => route('dashboard.mail.temp.show', $inbox), 'bodyUrl' => route('dashboard.mail.temp.message.body', [$inbox, $message->public_id])])
@endsection
