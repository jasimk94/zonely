@extends('layouts.app')
@section('title', $subdomain->fqdn)
@section('content')
<x-page-header :title="$subdomain->fqdn" eyebrow="Subdomain">
    <x-slot:actions>
        <form method="POST" action="{{ route('dashboard.subdomains.verify', $subdomain) }}">@csrf<button class="btn-secondary">Check DNS</button></form>
        @if ($subdomain->status === 'failed')<form method="POST" action="{{ route('dashboard.subdomains.retry', $subdomain) }}">@csrf<button class="btn-primary">Retry provisioning</button></form>@endif
    </x-slot:actions>
</x-page-header>

@unless ($subdomain->domain->subdomainEnabled())
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Subdomain service on <strong>{{ $subdomain->domain->displayName() }}</strong> is currently turned off by the platform. Your subdomain is kept according to the platform's policy, but changes may be restricted.</div>
@endunless
@if ($subdomain->last_error && in_array($subdomain->status, ['failed', 'suspended', 'read_only'], true))
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $subdomain->last_error }}</div>
@endif

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Overview</h2><x-badge :status="$subdomain->status" /></div>
            <dl class="grid gap-x-6 gap-y-4 p-6 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Full name</dt><dd class="mt-0.5 flex items-center gap-2 font-mono">{{ $subdomain->fqdn }} <button type="button" class="btn-ghost btn-sm" data-copy="{{ $subdomain->fqdn }}">Copy</button></dd></div>
                <div><dt class="text-slate-500">Parent domain</dt><dd class="mt-0.5 font-mono">{{ $subdomain->domain->displayName() }}</dd></div>
                <div><dt class="text-slate-500">Record</dt><dd class="mt-0.5 font-mono">{{ $subdomain->record_type }} → {{ $subdomain->target }}</dd></div>
                <div><dt class="text-slate-500">Proxy / TTL</dt><dd class="mt-0.5">{{ $subdomain->proxied ? 'Proxied' : 'DNS only' }} · {{ $subdomain->ttl === 1 ? 'Auto' : $subdomain->ttl.'s' }}</dd></div>
                <div><dt class="text-slate-500">Last DNS check</dt><dd class="mt-0.5">{{ $subdomain->last_verified_at ? $subdomain->last_verification_result.' ('.$subdomain->last_verified_at->diffForHumans().')' : 'Not checked yet' }}</dd></div>
                <div><dt class="text-slate-500">Created</dt><dd class="mt-0.5">{{ $subdomain->created_at->toDayDateTimeString() }}</dd></div>
            </dl>
            <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">DNS changes usually apply within minutes but can take longer to reach every resolver.</p>
        </div>

        @if ($canCustomTarget && $subdomain->isWritable())
        <form method="POST" action="{{ route('dashboard.subdomains.update', $subdomain) }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">Change target</h2></div>
            <div class="grid gap-4 p-6 sm:grid-cols-3">
                <div><label class="label" for="record_type">Type</label><select id="record_type" name="record_type" class="input">@foreach (['CNAME', 'A', 'AAAA'] as $t)<option @selected($subdomain->record_type === $t)>{{ $t }}</option>@endforeach</select></div>
                <x-field name="target" label="Target" :value="$subdomain->target" class="sm:col-span-2" required />
            </div>
            <div class="flex justify-end border-t border-slate-100 px-6 py-3"><button class="btn-primary">Save target</button></div>
        </form>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="card-title">DNS records</h2><span class="text-xs text-slate-500">Extra records under this subdomain</span></div>
            @if ($records->isEmpty())
                <p class="px-6 py-5 text-sm text-slate-500">No extra records.</p>
            @else
                <div class="table-wrap"><table class="table" data-stack>
                    <thead><tr><th>Type</th><th>Name</th><th>Content</th><th>TTL</th><th>Status</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($records as $r)
                        <tr>
                            <td data-label="Type" class="font-mono">{{ $r->type }}</td>
                            <td data-label="Name" class="font-mono text-xs">{{ $r->name }}</td>
                            <td data-label="Content" class="max-w-xs truncate font-mono text-xs" title="{{ $r->content }}">@if ($r->priority !== null)<span class="text-slate-400">{{ $r->priority }}</span> @endif{{ $r->content }}</td>
                            <td data-label="TTL">{{ $r->ttl === 1 ? 'Auto' : $r->ttl }}</td>
                            <td data-label="Status"><x-badge :status="$r->status" /></td>
                            <td class="text-right">@if ($canManageDns)
                                <form method="POST" action="{{ route('dashboard.subdomains.records.destroy', [$subdomain, $r->id]) }}" data-confirm="{{ $r->is_critical ? 'This record may affect mail delivery. Delete anyway?' : 'Delete this DNS record?' }}">@csrf @method('DELETE')@if ($r->is_critical)<input type="hidden" name="confirm_critical" value="1">@endif<button class="btn-ghost btn-sm text-rose-600">Delete</button></form>
                            @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
            @if ($canManageDns)
                <form method="POST" action="{{ route('dashboard.subdomains.records.store', $subdomain) }}" class="grid gap-3 border-t border-slate-100 p-6 sm:grid-cols-6" x-data="{ type: 'TXT' }">
                    @csrf
                    <div><label class="label" for="type">Type</label><select id="type" name="type" x-model="type" class="input">@foreach (config('platform.subdomain.customer_dns_record_types') as $t)<option>{{ $t }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label" for="name">Name</label><div class="flex items-center gap-1"><input id="name" name="name" class="input font-mono" placeholder="@" value="{{ old('name') }}"></div><p class="hint">Relative to {{ $subdomain->fqdn }}</p></div>
                    <div class="sm:col-span-3"><label class="label" for="content">Content</label><input id="content" name="content" class="input font-mono" value="{{ old('content') }}" required></div>
                    <div x-show="type === 'MX'"><label class="label" for="priority">Priority</label><input id="priority" name="priority" type="number" min="0" max="65535" class="input" value="10"></div>
                    <div><label class="label" for="ttl">TTL</label><select id="ttl" name="ttl" class="input"><option value="1">Auto</option><option value="300">5 min</option><option value="3600">1 hour</option><option value="86400">1 day</option></select></div>
                    <div class="flex items-end sm:col-span-2"><label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="confirm_critical" value="1" class="checkbox"> I understand MX/SPF/DKIM changes can affect mail</label></div>
                    <div class="flex items-end justify-end sm:col-span-2"><button class="btn-primary">Add record</button></div>
                </form>
            @else
                <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">Advanced DNS management is not available for this subdomain on your plan, or the subdomain is not active.</p>
            @endif
        </div>
    </div>

    <div class="space-y-6">
        <div class="card card-body space-y-3">
            <h2 class="card-title">Actions</h2>
            @if ($subdomain->status === 'active')
                <form method="POST" action="{{ route('dashboard.subdomains.suspend', $subdomain) }}" data-confirm="Suspend this subdomain? Its DNS record will be removed until you resume it.">@csrf<button class="btn-secondary w-full">Suspend</button></form>
            @elseif ($subdomain->status === 'suspended')
                <form method="POST" action="{{ route('dashboard.subdomains.resume', $subdomain) }}">@csrf<button class="btn-secondary w-full">Resume</button></form>
            @endif
            @if (! in_array($subdomain->status, ['deleting', 'deleted'], true))
                <form method="POST" action="{{ route('dashboard.subdomains.destroy', $subdomain) }}" data-confirm="Delete {{ $subdomain->fqdn }}? This removes its DNS records and cannot be undone.">@csrf @method('DELETE')<button class="btn-danger w-full">Delete subdomain</button></form>
            @endif
        </div>
        <div class="card">
            <div class="card-header"><h2 class="card-title">History</h2></div>
            <ul class="divide-y divide-slate-100">
                @forelse ($history as $h)
                    <li class="px-5 py-3 text-sm"><p class="text-slate-700">{{ \Illuminate\Support\Str::of($h->action)->after('subdomain.')->replace('_', ' ')->ucfirst() }}</p><p class="text-xs text-slate-500">{{ $h->created_at->toDayDateTimeString() }}</p></li>
                @empty
                    <li class="px-5 py-4 text-sm text-slate-500">No history.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
