@extends('layouts.admin')
@section('title', 'API')
@section('content')
<x-page-header title="API settings" eyebrow="System" subtitle="REST API v1 with Sanctum bearer tokens. Access is controlled by the api.access plan feature.">
    <x-slot:actions><a href="{{ url('/docs/api') }}" class="btn-secondary">API reference</a></x-slot:actions>
</x-page-header>
<div class="grid gap-4 sm:grid-cols-3 mb-6">
    <x-stat label="Issued tokens" :value="$tokenCount" />
    <x-stat label="Base URL" :value="'/api/v1'" />
    <x-stat label="Rate limit" value="60/min per token" hint="Sensitive actions are limited further." />
</div>
<div class="card">
    <div class="card-header"><h2 class="card-title">Recent tokens</h2></div>
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Owner</th><th>Name</th><th>Last used</th><th>Expires</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($recentTokens as $t)
            <tr><td data-label="Owner" class="text-xs">{{ $t->tokenable?->email }}</td><td data-label="Name">{{ $t->name }}</td><td data-label="Last used" class="text-xs">{{ $t->last_used_at?->diffForHumans() ?? 'never' }}</td><td data-label="Expires" class="text-xs">{{ $t->expires_at?->toDateString() ?? 'never' }}</td></tr>
        @empty
            <tr><td colspan="4"><x-empty title="No tokens" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
