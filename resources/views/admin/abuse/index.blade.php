@extends('layouts.admin')
@section('title', 'Abuse reports')
@section('content')
<x-page-header title="Abuse reports" eyebrow="Trust & support" />
<div class="mb-4 flex flex-wrap gap-2 text-sm">@foreach (['open', 'investigating', 'actioned', 'dismissed', 'all'] as $s)<a href="{{ route('admin.abuse', ['status' => $s]) }}" class="rounded-full px-3 py-1 no-underline {{ request('status', 'open') === $s ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">{{ ucfirst($s) }}</a>@endforeach</div>
<div class="space-y-4">
    @forelse ($reports as $r)
        <div class="card">
            <div class="card-header"><div><p class="font-medium text-slate-900">{{ ucfirst($r->category) }} · {{ $r->target_type }}: <span class="font-mono">{{ $r->target_value }}</span></p><p class="text-xs text-slate-500">{{ $r->created_at->toDayDateTimeString() }} · reporter {{ $r->reporter?->email ?? $r->reporter_email ?? 'anonymous' }} · {{ $r->reporter_ip }}</p></div><x-badge :status="$r->status" /></div>
            <div class="grid gap-4 p-6 lg:grid-cols-2">
                <p class="whitespace-pre-line break-words text-sm text-slate-700">{{ $r->description }}</p>
                <form method="POST" action="{{ route('admin.abuse.update', $r) }}" class="space-y-3">
                    @csrf @method('PUT')
                    <select name="status" class="input" aria-label="Status">@foreach (['open', 'investigating', 'actioned', 'dismissed'] as $s)<option @selected($r->status === $s)>{{ $s }}</option>@endforeach</select>
                    <textarea name="resolution" rows="2" class="input" placeholder="Resolution notes" aria-label="Resolution">{{ $r->resolution }}</textarea>
                    @if (in_array($r->target_type, ['subdomain', 'temp_inbox', 'mailbox'], true))<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="suspend_target" value="1" class="checkbox"> Suspend the reported {{ str_replace('_', ' ', $r->target_type) }}</label>@endif
                    <div class="flex items-center justify-between"><span class="text-xs text-slate-500">{{ $r->handler ? 'Handled by '.$r->handler->name : '' }}</span><button class="btn-primary btn-sm">Update</button></div>
                </form>
            </div>
        </div>
    @empty
        <div class="card"><x-empty title="No reports" /></div>
    @endforelse
    {{ $reports->links() }}
</div>
@endsection
