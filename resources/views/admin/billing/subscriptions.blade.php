@extends('layouts.admin')
@section('title', 'Subscriptions')
@section('content')
<x-page-header title="Subscriptions" eyebrow="Billing" />
<div class="card">
    @include('admin.billing._filter', ['statuses' => \App\Models\Subscription::STATUSES])
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Customer</th><th>Plan</th><th>Period</th><th>Status</th><th>Change status</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($subscriptions as $s)
            <tr>
                <td data-label="Customer"><a href="{{ route('admin.customers.show', $s->user) }}">{{ $s->user->email }}</a></td>
                <td data-label="Plan">{{ $s->plan->name }} · {{ $s->interval }}@if ($s->cancel_at_period_end)<span class="block text-xs text-amber-600">cancels at period end</span>@endif</td>
                <td data-label="Period" class="text-xs">{{ $s->current_period_start?->toDateString() }} – {{ $s->current_period_end?->toDateString() ?? '∞' }}</td>
                <td data-label="Status"><x-badge :status="$s->status" /></td>
                <td><form method="POST" action="{{ route('admin.subscriptions.status', $s) }}" class="flex gap-2" data-confirm="Change subscription status? This is logged.">@csrf<select name="status" class="input py-1 text-xs" aria-label="New status">@foreach (\App\Models\Subscription::STATUSES as $st)<option @selected($s->status === $st)>{{ $st }}</option>@endforeach</select><button class="btn-secondary btn-sm">Set</button></form></td>
            </tr>
        @empty
            <tr><td colspan="5"><x-empty title="No subscriptions" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $subscriptions->links() }}</div>
</div>
@endsection
