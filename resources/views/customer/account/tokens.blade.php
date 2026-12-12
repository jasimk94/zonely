@extends('layouts.app')
@section('title', 'API tokens')
@section('content')
<x-page-header title="API tokens" eyebrow="Account" subtitle="Personal access tokens for the REST API (/api/v1)." >
    <x-slot:actions><a href="{{ url('/docs/api') }}" class="btn-secondary">API reference</a></x-slot:actions>
</x-page-header>
@if (session('plain_token'))
    <div class="mb-6 rounded-lg border border-emerald-300 bg-emerald-50 p-4">
        <p class="text-sm font-medium text-emerald-900">New token — copy it now, it won't be shown again</p>
        <div class="mt-2 flex flex-wrap items-center gap-2"><code class="break-all rounded bg-white px-3 py-1.5 font-mono text-xs ring-1 ring-emerald-200">{{ session('plain_token') }}</code><button type="button" class="btn-secondary btn-sm" data-copy="{{ session('plain_token') }}">Copy</button></div>
    </div>
@endif
@if ($allowed)
    <form method="POST" action="{{ route('dashboard.account.tokens.store') }}" class="card mb-6 flex max-w-3xl flex-col gap-3 p-6 sm:flex-row sm:items-end">
        @csrf
        <x-field name="name" label="Token name" required class="sm:flex-1" placeholder="CI deploy" />
        <div><label class="label" for="expires_days">Expires</label><select id="expires_days" name="expires_days" class="input"><option value="30">30 days</option><option value="90" selected>90 days</option><option value="365">1 year</option></select></div>
        <button class="btn-primary">Create token</button>
    </form>
@else
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">API access isn't included in your plan. <a href="{{ route('dashboard.billing.plans') }}">Upgrade</a> to create tokens.</div>
@endif
<div class="card max-w-3xl">
    @if ($tokens->isEmpty())
        <x-empty title="No tokens" />
    @else
        <div class="table-wrap"><table class="table" data-stack>
            <thead><tr><th>Name</th><th>Last used</th><th>Expires</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($tokens as $t)
                <tr><td data-label="Name" class="font-medium">{{ $t->name }}</td><td data-label="Last used" class="text-xs">{{ $t->last_used_at?->diffForHumans() ?? 'Never' }}</td><td data-label="Expires" class="text-xs">{{ $t->expires_at?->toFormattedDateString() ?? 'Never' }}</td>
                <td class="text-right"><form method="POST" action="{{ route('dashboard.account.tokens.destroy', $t->id) }}" data-confirm="Revoke this token?">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-rose-600">Revoke</button></form></td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>
@endsection
