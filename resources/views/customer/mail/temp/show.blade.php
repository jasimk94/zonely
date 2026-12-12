@extends('layouts.app')
@section('title', $inbox->address)
@section('content')
<x-page-header :title="$inbox->address" eyebrow="Temporary inbox">
    <x-slot:actions>
        @if ($inbox->isLive())<form method="POST" action="{{ route('dashboard.mail.temp.extend', $inbox) }}">@csrf<button class="btn-secondary">Extend lifetime</button></form>@endif
        <form method="POST" action="{{ route('dashboard.mail.temp.destroy', $inbox) }}" data-confirm="Delete this inbox and all its messages?">@csrf @method('DELETE')<button class="btn-danger">Delete</button></form>
    </x-slot:actions>
</x-page-header>
@include('partials.inbox', ['pollUrl' => route('dashboard.mail.temp.messages', $inbox), 'messageBase' => url('/dashboard/mail/temp/'.$inbox->public_id.'/messages')])
@endsection
