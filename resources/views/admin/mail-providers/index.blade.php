@extends('layouts.admin')
@section('title', 'Mail providers')
@section('content')
<x-page-header title="Mail provider profiles" eyebrow="Mail" subtitle="Mail hosting is pluggable. DNS records come exactly from the provider; nothing is invented.">
    <x-slot:actions><a href="{{ route('admin.mail-providers.create') }}" class="btn-primary">New profile</a></x-slot:actions>
</x-page-header>
<div class="card">
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Name</th><th>Driver</th><th>Capabilities</th><th>DNS records</th><th>Status</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($profiles as $p)
            <tr>
                <td data-label="Name" class="font-medium">{{ $p->name }}</td><td data-label="Driver" class="font-mono text-xs">{{ $p->driver }}</td>
                <td data-label="Capabilities"><div class="flex flex-wrap gap-1">@foreach (['temp_mail' => 'Temp', 'mailbox' => 'Mailbox', 'forwarding' => 'Forwarding'] as $k => $l)<x-switch-badge :on="$p->supports($k)" :label="$l" />@endforeach</div></td>
                <td data-label="DNS records">{{ count($p->dns_records ?? []) }}</td>
                <td data-label="Status"><x-badge :status="$p->is_active ? 'active' : 'paused'" /></td>
                <td class="text-right"><a href="{{ route('admin.mail-providers.edit', $p) }}" class="btn-ghost btn-sm">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="6"><x-empty title="No mail providers" /></td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
