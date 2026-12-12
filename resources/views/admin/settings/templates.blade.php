@extends('layouts.admin')
@section('title', 'Notification templates')
@section('content')
<x-page-header title="Notification templates" eyebrow="System" subtitle="Plain text. Placeholders in {braces} are filled in and escaped when sent." />
<div class="space-y-4">
    @foreach ($templates as $t)
        <form method="POST" action="{{ route('admin.templates.update', $t['key']) }}" class="card" x-data="{ open: false }">
            @csrf @method('PUT')
            <div class="card-header cursor-pointer" @click="open = !open"><div><p class="font-mono text-sm">{{ $t['key'] }}</p><p class="text-xs text-slate-500">{{ $t['subject'] }}</p></div>@if ($t['custom'])<span class="text-xs text-brand">customized</span>@endif</div>
            <div x-show="open" x-cloak class="space-y-3 p-6">
                <input name="subject" value="{{ $t['subject'] }}" class="input" required aria-label="Subject">
                <textarea name="body" rows="4" class="input font-mono text-xs" required aria-label="Body">{{ $t['body'] }}</textarea>
                <div class="flex justify-end"><button class="btn-primary btn-sm">Save template</button></div>
            </div>
        </form>
    @endforeach
</div>
@endsection
