@extends('layouts.public')
@section('title', 'Pricing')
@section('content')
<div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
    <div class="mb-10 text-center">
        <h1 class="text-4xl font-semibold tracking-tight text-slate-900">Plans & pricing</h1>
        <p class="mt-3 text-slate-600">Prices in BDT. Pay securely with bKash. Cancel any time — your resources are never silently deleted.</p>
    </div>
    @include('partials.plan-cards')
</div>
@endsection
