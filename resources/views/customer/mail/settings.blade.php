@extends('layouts.app')
@section('title', 'Mail settings')
@section('content')
<x-page-header title="Mail settings" eyebrow="Mail" subtitle="What your current plan includes for mail." />
<div class="card max-w-2xl">
    <dl class="divide-y divide-slate-100">
        @foreach ($features as $label => $value)<div class="flex justify-between gap-4 px-6 py-4 text-sm"><dt class="text-slate-600">{{ $label }}</dt><dd class="font-medium text-slate-900">{{ $value }}</dd></div>@endforeach
    </dl>
    <div class="border-t border-slate-100 px-6 py-4"><a href="{{ route('dashboard.billing.plans') }}" class="btn-secondary btn-sm">Change plan</a></div>
</div>
@endsection
