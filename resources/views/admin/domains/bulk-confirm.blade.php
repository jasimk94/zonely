@extends('layouts.admin')
@section('title', 'Confirm bulk action')
@section('content')
@php $label = \Illuminate\Support\Str::of($data['action'])->replace('_', ' ')->ucfirst(); @endphp
<x-page-header :title="'Confirm: '.$label" eyebrow="Domains & DNS" :subtitle="$preview['selected'].' selected · '.$preview['will_change'].' will change'" />
<form method="POST" action="{{ route('admin.domains.bulk') }}" class="card max-w-4xl" x-data="{ policy: 'keep_active' }">
    @csrf
    <input type="hidden" name="action" value="{{ $data['action'] }}">
    @foreach ($data['domains'] as $id)<input type="hidden" name="domains[]" value="{{ $id }}">@endforeach
    @foreach ($data['plan_ids'] ?? [] as $id)<input type="hidden" name="plan_ids[]" value="{{ $id }}">@endforeach
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Domain</th><th>Change</th><th>Existing subdomains affected</th><th>Existing mailboxes affected</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($preview['domains'] as $row)
            <tr>
                <td data-label="Domain" class="font-mono">{{ $row['name'] }}</td>
                <td data-label="Change">@forelse ($row['changes'] as $k => $v)<span class="mr-1 text-xs">{{ str_replace('_enabled', '', $k) }} → <strong>{{ $v ? 'ON' : 'OFF' }}</strong></span>@empty<span class="text-xs text-slate-400">{{ isset(\App\Services\Domains\DomainCapabilityService::BULK_ACTIONS[$data['action']]) ? 'no change' : $label }}</span>@endforelse</td>
                <td data-label="Subdomains">{{ $row['existing_subdomains'] }}</td>
                <td data-label="Mailboxes">{{ $row['existing_mail'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="space-y-4 border-t border-slate-100 p-6 text-sm">
        @if (in_array($data['action'], ['disable_subdomain', 'disable_both'], true))
            <div class="grid gap-3 sm:grid-cols-2"><div><label class="label">Existing subdomains</label><select name="subdomain_off_policy" x-model="policy" class="input"><option value="keep_active">Keep active</option><option value="read_only">Read-only</option><option value="suspend">Suspend</option><option value="migrate">Migrate</option></select></div>
            <div x-show="policy === 'migrate'"><label class="label">Migrate to</label><select name="migrate_to_domain_id" class="input">@foreach ($otherDomains as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div></div>
        @endif
        @if (in_array($data['action'], ['disable_mail', 'disable_both'], true))
            <div class="max-w-xs"><label class="label">Existing mailboxes</label><select name="mail_off_policy" class="input"><option value="keep_active">Keep active</option><option value="read_only">Read-only</option><option value="suspend">Suspend</option></select></div>
        @endif
        @if ($plans->isNotEmpty())<p>Plans: {{ $plans->pluck('name')->implode(', ') }}</p>@endif
        <p class="text-slate-500">Each change is applied per domain and recorded in the audit log. Resources are never deleted by this action.</p>
        <label class="flex items-center gap-2"><input type="checkbox" name="confirmed" value="1" class="checkbox" required> I've reviewed the impact above</label>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('admin.domains') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Apply to {{ $preview['selected'] }} domain(s)</button></div>
</form>
@endsection
