@extends('layouts.admin')
@section('title', 'Branding')
@section('content')
<x-page-header title="Branding" eyebrow="System" subtitle="Your site name, logo, favicon and colours, used on every page, email and invoice." />
<form method="POST" action="{{ route('admin.branding.update') }}" enctype="multipart/form-data" class="card max-w-3xl">
    @csrf
    <div class="card-body space-y-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="name" label="Site name" :value="$branding['name']" required />
            <x-field name="support_email" label="Support email" type="email" :value="$branding['support_email']" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (['primary' => 'Primary colour', 'accent' => 'Accent colour'] as $k => $l)
                <div><label class="label" for="{{ $k }}">{{ $l }}</label>
                    <div class="flex items-center gap-2"><input type="color" id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $branding[$k]) }}" class="h-10 w-14 cursor-pointer rounded border border-slate-200 bg-white p-1"><span class="font-mono text-xs text-slate-500">{{ $branding[$k] }}</span></div>
                    @error($k)<p class="error">{{ $message }}</p>@enderror</div>
            @endforeach
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (['logo' => ['Logo', 'PNG, JPG or WebP, max 1 MB'], 'favicon' => ['Favicon', 'PNG or ICO, max 256 KB']] as $k => [$l, $h])
                <div>
                    <label class="label" for="{{ $k }}">{{ $l }}</label>
                    @if ($branding[$k.'_path'])
                        <div class="mb-2 flex items-center gap-3"><img src="{{ asset('storage/'.$branding[$k.'_path']) }}" alt="" class="h-10 max-w-32 rounded border border-slate-200 bg-white object-contain p-1">
                        <label class="flex items-center gap-1 text-xs text-slate-600"><input type="checkbox" name="remove_{{ $k }}" value="1" class="rounded border-slate-300"> Remove</label></div>
                    @endif
                    <input type="file" id="{{ $k }}" name="{{ $k }}" accept="{{ $k === 'logo' ? 'image/png,image/jpeg,image/webp' : 'image/png,image/x-icon,.ico' }}" class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium">
                    <p class="hint">{{ $h }}</p>
                    @error($k)<p class="error">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </div>
    <div class="flex justify-end border-t border-slate-100 px-5 py-4 sm:px-6"><button class="btn-primary">Save branding</button></div>
</form>
@endsection
