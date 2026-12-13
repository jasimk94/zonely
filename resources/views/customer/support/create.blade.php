@extends('layouts.app')
@section('title', 'New ticket')
@section('content')
<x-page-header title="New support ticket" eyebrow="Account" />
<form method="POST" action="{{ route('dashboard.support.store') }}" class="card max-w-2xl">
    @csrf
    <div class="grid gap-4 p-6 sm:grid-cols-2">
        <x-field name="subject" label="Subject" required class="sm:col-span-2" maxlength="200" />
        <div><label class="label" for="category">Category</label><select id="category" name="category" class="input">@foreach ($categories as $c)<option value="{{ $c }}" @selected(old('category') === $c)>{{ $c === 'subdomain' ? 'Domain' : ucfirst($c) }}</option>@endforeach</select></div>
        <div><label class="label" for="priority">Priority</label><select id="priority" name="priority" class="input"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option></select></div>
        <div class="sm:col-span-2"><label class="label" for="body">Message</label><textarea id="body" name="body" rows="7" class="input" required maxlength="10000">{{ old('body') }}</textarea>@error('body')<p class="error">{{ $message }}</p>@enderror<p class="hint">Never include passwords or API tokens.</p></div>
    </div>
    <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Submit ticket</button></div>
</form>
@endsection
