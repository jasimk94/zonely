@extends('layouts.admin')
@section('title', 'Customer domains')
@section('content')
<x-page-header title="Customer domains" eyebrow="People" subtitle="Every domain customers created. Pause (suspend) or resume many at once; paused domains keep their settings." />
@php $canManage = auth()->user()->hasPermission('customers.manage'); @endphp
<div class="card">
    <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
        <input name="q" value="{{ request('q') }}" class="input sm:flex-1" placeholder="Search name…" aria-label="Search">
        <select name="status" class="input sm:w-40" aria-label="Status"><option value="">Any status</option>@foreach (['active', 'pending', 'suspended', 'failed', 'read_only', 'deleting'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ str_replace('_', ' ', $s) }}</option>@endforeach</select>
        <button class="btn-secondary">Filter</button>
    </form>
    @if ($canManage)
        @include('admin.services._bulk-bar', ['formId' => 'bulk-subdomains', 'action' => route('admin.subdomains.bulk'), 'actions' => ['suspend' => 'Pause (suspend)', 'resume' => 'Resume']])
    @endif
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr>@if ($canManage)<th class="w-8"><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll('input[form=bulk-subdomains]').forEach(c => c.checked = this.checked); this.dispatchEvent(new Event('change', {bubbles: true}))"></th>@endif<th>Domain</th><th>Owner</th><th>Record</th><th>Status</th><th>Created</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($items as $s)
            <tr>
                @if ($canManage)<td><input type="checkbox" name="ids[]" value="{{ $s->id }}" form="bulk-subdomains" aria-label="Select {{ $s->fqdn }}"></td>@endif
                <td data-label="Domain" class="font-mono">{{ $s->fqdn }}</td>
                <td data-label="Owner">@if ($s->user)<a href="{{ route('admin.customers.show', $s->user) }}">{{ $s->user->email }}</a>@endif</td>
                <td data-label="Record" class="font-mono text-xs">{{ $s->record_type }} {{ \Illuminate\Support\Str::limit($s->target, 30) }}</td>
                <td data-label="Status"><x-badge :status="$s->status" /></td>
                <td data-label="Created" class="text-xs">{{ $s->created_at->toFormattedDateString() }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-slate-500">No customer domains.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $items->links() }}</div>
</div>
@endsection
