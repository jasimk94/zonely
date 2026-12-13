@extends('layouts.app')
@section('title', $item->fqdn)
@section('content')
@php
    $tabs = ['overview' => 'Overview', 'dns' => 'DNS Management', 'nameservers' => 'Nameservers', 'configuration' => 'Settings', 'renewal' => 'Renewal', 'activity' => 'Activity'];
    $statusLabel = match ($item->status) { 'active' => 'Active', 'pending' => 'Setting up', 'expired' => 'Expired', 'failed' => 'Setup failed', 'suspended' => 'Paused', 'read_only' => 'Read-only', 'deleting' => 'Deleting', default => ucfirst($item->status) };
    $daysLeft = $item->expires_at ? (int) now()->startOfDay()->diffInDays($item->expires_at->copy()->startOfDay(), false) : null;
    $ownerPaused = $item->status === 'suspended' && str_starts_with((string) $item->last_error, 'Suspended by owner');
@endphp

<div class="mb-2"><a href="{{ route('dashboard.domains') }}" class="text-sm text-slate-500 no-underline hover:text-slate-700">← My Domain</a></div>
<x-page-header :title="$item->fqdn" eyebrow="Manage Domain">
    <x-slot:actions>
        <x-badge :status="$item->status === 'suspended' ? 'off' : $item->status">{{ $statusLabel }}</x-badge>
        <a href="https://{{ $item->fqdn }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">Visit</a>
    </x-slot:actions>
</x-page-header>

@if ($item->status === 'expired')
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">This domain expired on {{ $item->expires_at?->toFormattedDateString() }} and its DNS is switched off. <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'renewal']) }}" class="font-medium">Renew now</a> to restore it.</div>
@elseif ($item->status === 'failed')
    <div class="mb-6 flex flex-col gap-3 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 sm:flex-row sm:items-center sm:justify-between">
        <span>Setup failed: {{ str_contains((string) $item->last_error, 'API token') ? 'a platform configuration problem at our DNS provider. Our team has been notified; your domain is set up automatically once it is fixed, or click Retry setup later.' : $item->last_error }}</span>
        <form method="POST" action="{{ route('dashboard.domains.retry', $item) }}">@csrf<button class="btn-secondary btn-sm">Retry setup</button></form>
    </div>
@elseif ($item->status === 'pending')
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">We are applying your changes in DNS. This usually takes a few seconds; refresh to see the result.@if ($item->last_error) <span class="block text-xs">Last attempt: {{ $item->last_error }} — retrying automatically.</span>@endif</div>
@elseif ($item->status === 'suspended')
    <div class="mb-6 rounded-lg border border-slate-200 bg-slate-100 px-4 py-3 text-sm text-slate-700">{{ $ownerPaused ? 'You paused this domain. Its DNS records are withdrawn until you resume it.' : 'This domain was suspended by an administrator. Contact support for help.' }}</div>
@elseif (! $serviceOn)
    <div class="mb-6 rounded-lg border border-slate-200 bg-slate-100 px-4 py-3 text-sm text-slate-700">New changes on .{{ $item->domain->name }} are temporarily unavailable. Your domain keeps working.</div>
@elseif ($daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 30)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Expires in {{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }}. {{ $item->auto_renew ? 'Auto-renew will charge your balance.' : 'Auto-renew is off.' }} <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'renewal']) }}" class="font-medium">Renew</a></div>
@endif

<nav class="-mx-4 mb-6 overflow-x-auto border-b border-slate-200 px-4 sm:mx-0 sm:px-0" aria-label="Domain sections">
    <ul class="flex min-w-max gap-1">
        @foreach ($tabs as $key => $label)
            <li><a href="{{ route('dashboard.domains.show', [$item, 'tab' => $key]) }}" class="-mb-px inline-block border-b-2 px-3 py-2.5 text-sm font-medium no-underline {{ $tab === $key ? 'border-brand text-brand' : 'border-transparent text-slate-500 hover:text-slate-800' }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a></li>
        @endforeach
    </ul>
</nav>

{{-- ===================== OVERVIEW ===================== --}}
@if ($tab === 'overview')
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-stat label="Status" :value="$statusLabel" />
    <x-stat label="Expiration Date" :value="$item->expires_at?->toFormattedDateString() ?? '—'" :hint="$daysLeft !== null ? ($daysLeft >= 0 ? $daysLeft.' days left' : 'Expired') : null" />
    <x-stat label="Purchase Date" :value="($item->purchased_at ?? $item->created_at)->toFormattedDateString()" />
    <x-stat label="Auto-renew" :value="$item->auto_renew ? 'On' : 'Off'" />
</div>
<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Domain information</h2></div>
        <dl class="divide-y divide-slate-100 text-sm">
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Domain</dt><dd class="font-mono">{{ $item->fqdn }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Extension</dt><dd class="font-mono">.{{ $item->domain->name }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">DNS</dt><dd>{{ $item->nameserver_mode === 'custom' ? 'Custom nameservers' : 'Managed here' }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Points to</dt><dd class="truncate font-mono text-xs">{{ $item->nameserver_mode === 'custom' ? '—' : $item->record_type.' '.$item->target }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Last DNS check</dt><dd class="text-xs">{{ $item->last_verified_at ? ucfirst($item->last_verification_result).' · '.$item->last_verified_at->diffForHumans() : 'Not checked yet' }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-3"><dt class="text-slate-500">Paid</dt><dd>{{ (float) $item->price_paid > 0 ? 'BDT '.$item->price_paid : 'Free' }}</dd></div>
        </dl>
    </div>
    <div class="card">
        <div class="card-header"><h2 class="card-title">Quick actions</h2></div>
        <div class="grid gap-2 p-5 sm:grid-cols-2">
            <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'dns']) }}" class="btn-secondary">Manage DNS</a>
            <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'nameservers']) }}" class="btn-secondary">Nameservers</a>
            <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'renewal']) }}" class="btn-secondary">Renew domain</a>
            <form method="POST" action="{{ route('dashboard.domains.verify', $item) }}">@csrf<button class="btn-secondary w-full" @disabled($item->status !== 'active')>Check DNS now</button></form>
        </div>
    </div>
</div>
@endif

{{-- ===================== DNS ===================== --}}
@if ($tab === 'dns')
@if ($item->nameserver_mode === 'custom')
    <div class="card card-body text-sm text-slate-600">This domain uses custom nameservers ({{ implode(', ', $item->nameservers ?? []) }}), so its DNS records are managed at that DNS provider. <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'nameservers']) }}">Switch back to platform DNS</a> to manage records here.</div>
@else
<div class="card">
    <div class="card-header flex items-center justify-between"><h2 class="card-title">DNS records</h2><span class="text-xs text-slate-500">Changes are published to Cloudflare immediately</span></div>
    @if ($records->isEmpty())
        <x-empty title="No DNS records yet" text="Your main record appears here once setup completes." />
    @else
    <div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Type</th><th>Name</th><th>Content</th><th>TTL</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($records as $r)
            <tr x-data="{ edit: false }">
                <td data-label="Type"><span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-xs">{{ $r->type }}</span></td>
                <td data-label="Name" class="font-mono text-xs">{{ $r->name }}</td>
                <td data-label="Content" class="font-mono text-xs">
                    <span x-show="!edit">{{ $r->type === 'MX' ? $r->priority.' ' : '' }}{{ \Illuminate\Support\Str::limit($r->content, 60) }}</span>
                    @if ($r->purpose === 'custom' && $canManageDns)
                        <form x-show="edit" x-cloak method="POST" action="{{ route('dashboard.domains.records.update', [$item, $r]) }}" class="flex flex-col gap-2 sm:flex-row">
                            @csrf @method('PUT')
                            @if ($r->type === 'MX')<input name="priority" type="number" value="{{ $r->priority }}" class="input sm:w-20" aria-label="Priority">@endif
                            <input name="content" value="{{ $r->content }}" class="input font-mono text-xs sm:flex-1" required aria-label="Content">
                            <select name="ttl" class="input sm:w-28" aria-label="TTL">@foreach ([1 => 'Auto', 300 => '5 min', 3600 => '1 hour', 86400 => '1 day'] as $v => $l)<option value="{{ $v }}" @selected($r->ttl == $v)>{{ $l }}</option>@endforeach</select>
                            @if ($r->is_critical)<label class="flex items-center gap-1 text-xs"><input type="checkbox" name="confirm_critical" value="1" class="checkbox">Confirm</label>@endif
                            <button class="btn-primary btn-sm">Save</button>
                        </form>
                    @endif
                </td>
                <td data-label="TTL" class="text-xs text-slate-500">{{ $r->ttl == 1 ? 'Auto' : $r->ttl.'s' }}</td>
                <td class="text-right">
                    @if ($r->purpose === 'subdomain')
                        <a href="{{ route('dashboard.domains.show', [$item, 'tab' => 'configuration']) }}" class="text-xs">Main record — change it in Settings</a>
                    @elseif ($r->status === 'suspended')
                        <span class="text-xs text-slate-500">Withdrawn while inactive</span>
                    @elseif ($canManageDns)
                        <div class="flex justify-end gap-1">
                            <button type="button" @click="edit = !edit" class="btn-ghost btn-sm" x-text="edit ? 'Cancel' : 'Edit'"></button>
                            <form method="POST" action="{{ route('dashboard.domains.records.destroy', [$item, $r]) }}" onsubmit="return confirm('Delete this DNS record?')">@csrf @method('DELETE')@if ($r->is_critical)<input type="hidden" name="confirm_critical" value="1">@endif<button class="btn-ghost btn-sm text-rose-600">Delete</button></form>
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>

<div class="card mt-6">
    <div class="card-header"><h2 class="card-title">Add DNS record</h2></div>
    @if (! $canManageDns)
        <div class="card-body text-sm text-slate-600">DNS records can be added once the domain is active.</div>
    @else
    <form method="POST" action="{{ route('dashboard.domains.records.store', $item) }}" class="card-body grid gap-4 sm:grid-cols-6" x-data="{ type: '{{ old('type', 'TXT') }}' }">
        @csrf
        <div class="sm:col-span-1"><label class="label" for="type">Type</label><select id="type" name="type" x-model="type" class="input">@foreach (config('platform.subdomain.customer_dns_record_types') as $t)<option>{{ $t }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="name">Name</label><div class="flex items-center"><input id="name" name="name" value="{{ old('name', '@') }}" class="input font-mono"></div><p class="hint">@ for {{ $item->fqdn }}, or e.g. www</p></div>
        <div class="sm:col-span-3"><label class="label" for="content">Content</label><input id="content" name="content" value="{{ old('content') }}" class="input font-mono" required placeholder="Value"></div>
        <div class="sm:col-span-2" x-show="type === 'MX'" x-cloak><label class="label" for="priority">Priority</label><input id="priority" name="priority" type="number" value="{{ old('priority', 10) }}" class="input"></div>
        <div class="sm:col-span-2"><label class="label" for="ttl">TTL</label><select id="ttl" name="ttl" class="input">@foreach ([1 => 'Auto', 300 => '5 minutes', 3600 => '1 hour', 86400 => '1 day'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
        <div class="flex items-end sm:col-span-2" x-show="type === 'MX'" x-cloak><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm_critical" value="1" class="checkbox">I understand this changes mail delivery</label></div>
        <div class="flex items-end sm:col-span-6"><button class="btn-primary">Add record</button></div>
        @foreach (['type', 'name', 'content', 'priority', 'ttl', 'confirm_critical'] as $f)@error($f)<p class="error sm:col-span-6">{{ $message }}</p>@enderror @endforeach
    </form>
    @endif
</div>
@endif
@endif

{{-- ===================== NAMESERVERS ===================== --}}
@if ($tab === 'nameservers')
<div class="grid gap-6 lg:grid-cols-3">
<form method="POST" action="{{ route('dashboard.domains.nameservers', $item) }}" class="card lg:col-span-2" x-data="{ mode: '{{ old('mode', $item->nameserver_mode) }}' }">
    @csrf
    <div class="card-header"><h2 class="card-title">Nameservers</h2></div>
    <div class="card-body space-y-4">
        <label class="flex cursor-pointer gap-3 rounded-lg border p-4" :class="mode === 'platform' ? 'border-brand bg-brand/5' : 'border-slate-200'">
            <input type="radio" name="mode" value="platform" x-model="mode" class="mt-1">
            <span><span class="block font-medium text-slate-900">Use our DNS (recommended)</span><span class="block text-sm text-slate-500">Manage records from the DNS Management tab. Changes go live through Cloudflare.</span></span>
        </label>
        <label class="flex cursor-pointer gap-3 rounded-lg border p-4" :class="mode === 'custom' ? 'border-brand bg-brand/5' : 'border-slate-200'">
            <input type="radio" name="mode" value="custom" x-model="mode" class="mt-1" @disabled(! $dnsPlan)>
            <span><span class="block font-medium text-slate-900">Use custom nameservers</span><span class="block text-sm text-slate-500">Delegate {{ $item->fqdn }} to another DNS provider.{{ $dnsPlan ? '' : ' Available on paid plans.' }}</span></span>
        </label>
        <div x-show="mode === 'custom'" x-cloak class="space-y-3">
            @php $ns = old('nameservers', $item->nameservers ?? []); @endphp
            @for ($i = 0; $i < 4; $i++)
                <div><label class="label" for="ns{{ $i }}">Nameserver {{ $i + 1 }}{{ $i < 2 ? ' *' : '' }}</label><input id="ns{{ $i }}" name="nameservers[]" value="{{ $ns[$i] ?? '' }}" class="input font-mono" placeholder="ns{{ $i + 1 }}.example-dns.com"></div>
            @endfor
            <label class="flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-800"><input type="checkbox" name="confirm" value="1" class="checkbox mt-0.5"> I understand the DNS records managed here will be removed and DNS for this domain will be answered by these nameservers.</label>
            @error('nameservers')<p class="error">{{ $message }}</p>@enderror
            @error('confirm')<p class="error">{{ $message }}</p>@enderror
        </div>
        <button class="btn-primary" @disabled($item->status !== 'active' || ! $serviceOn)>Save nameservers</button>
        @if ($item->status !== 'active')<p class="hint">Nameservers can be changed once the domain is active.</p>@endif
    </div>
</form>
<aside class="card h-fit">
    <div class="card-header"><h2 class="card-title">Current</h2></div>
    <div class="card-body space-y-3 text-sm">
        @if ($item->nameserver_mode === 'custom')
            <p class="text-slate-500">Delegated to:</p>
            <ul class="space-y-1 font-mono text-xs">@foreach ($item->nameservers ?? [] as $n)<li>{{ $n }}</li>@endforeach</ul>
        @else
            <p class="text-slate-500">Answered by our DNS{{ $platformNameservers ? ':' : '.' }}</p>
            @if ($platformNameservers)<ul class="space-y-1 font-mono text-xs">@foreach ($platformNameservers as $n)<li>{{ $n }}</li>@endforeach</ul>@endif
        @endif
        <p class="hint">Delegation is published as NS records for {{ $item->fqdn }} in the .{{ $item->domain->name }} zone. Changes usually propagate within minutes, but resolvers may cache old answers for up to an hour.</p>
    </div>
</aside>
</div>
@endif

{{-- ===================== SETTINGS (main record, pause, delete) ===================== --}}
@if ($tab === 'configuration')
<p class="mb-4 text-sm text-slate-600">Where your domain points, plus pause and delete. Extra records (MX, TXT, other names) go in DNS Management.</p>
<div class="grid gap-6 lg:grid-cols-2">
    <div class="card">
        <div class="card-header"><h2 class="card-title">Where {{ $item->fqdn }} points</h2></div>
        @if ($item->nameserver_mode === 'custom')
            <div class="card-body text-sm text-slate-600">Not used while custom nameservers are active.</div>
        @elseif ($canCustomTarget)
            <form method="POST" action="{{ route('dashboard.domains.update', $item) }}" class="card-body space-y-4">
                @csrf @method('PUT')
                <div><label class="label" for="record_type">Record type</label><select id="record_type" name="record_type" class="input">@foreach (['A', 'AAAA', 'CNAME'] as $t)<option @selected($item->record_type === $t)>{{ $t }}</option>@endforeach</select></div>
                <x-field name="target" label="Points to" :value="$item->target" required class="font-mono" hint="An IPv4/IPv6 address or a hostname. Private and reserved addresses are not allowed." />
                <button class="btn-primary" @disabled(! in_array($item->status, ['active', 'failed']) || ! $serviceOn)>Save</button>
            </form>
        @else
            <div class="card-body text-sm text-slate-600">Points to <span class="font-mono">{{ $item->record_type }} {{ $item->target }}</span> (our hosting target).</div>
        @endif
    </div>
    <div class="space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="card-title">Domain status</h2></div>
            <div class="card-body space-y-3 text-sm">
                <p>Current status: <x-badge :status="$item->status === 'suspended' ? 'off' : $item->status">{{ $statusLabel }}</x-badge></p>
                @if ($item->status === 'active')
                    <form method="POST" action="{{ route('dashboard.domains.suspend', $item) }}" onsubmit="return confirm('Pause this domain? Its DNS records will stop resolving until you resume it.')">@csrf<button class="btn-secondary">Pause domain</button></form>
                    <p class="hint">Pausing withdraws all DNS records without deleting them.</p>
                @elseif ($ownerPaused)
                    <form method="POST" action="{{ route('dashboard.domains.resume', $item) }}">@csrf<button class="btn-primary">Resume domain</button></form>
                @endif
            </div>
        </div>
        <div class="card border-rose-200">
            <div class="card-header"><h2 class="card-title text-rose-700">Delete domain</h2></div>
            <form method="POST" action="{{ route('dashboard.domains.destroy', $item) }}" class="card-body space-y-3">
                @csrf @method('DELETE')
                <p class="text-sm text-slate-600">Deleting removes all DNS records and releases the name. This cannot be undone and is not refunded.</p>
                <x-field name="confirm_name" label="Type {{ $item->fqdn }} to confirm" autocomplete="off" />
                <button class="btn-danger" @disabled($item->status === 'deleting')>Delete domain</button>
            </form>
        </div>
    </div>
</div>
@endif

{{-- ===================== RENEWAL ===================== --}}
@if ($tab === 'renewal')
<div class="grid gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('dashboard.domains.renew', $item) }}" class="card" x-data="{ years: 1, price: {{ (float) $yearlyPrice }}, balance: {{ (float) $balance }}, get total() { return (this.price * this.years).toFixed(2) } }">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div class="card-header"><h2 class="card-title">Renew domain</h2></div>
        <div class="card-body space-y-4 text-sm">
            <div class="flex justify-between"><span class="text-slate-500">Expires</span><span class="font-medium">{{ $item->expires_at?->toFormattedDateString() ?? '—' }}</span></div>
            <div><label class="label" for="years">Renew for</label><select id="years" name="years" x-model.number="years" class="input">@for ($y = 1; $y <= 5; $y++)<option value="{{ $y }}">{{ $y }} {{ \Illuminate\Support\Str::plural('year', $y) }}</option>@endfor</select>@error('years')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="flex justify-between"><span class="text-slate-500">New expiry</span><span x-text="(() => { const b = new Date('{{ ($item->expires_at && $item->expires_at->isFuture() ? $item->expires_at : now())->toDateString() }}'); b.setFullYear(b.getFullYear() + years); return b.toDateString().slice(4) })()"></span></div>
            <div class="flex justify-between border-t border-slate-100 pt-3 text-base font-semibold"><span>Total</span><span x-text="total > 0 ? 'BDT ' + total : 'Free'"></span></div>
            <div class="flex justify-between text-slate-500"><span>Your balance</span><span>BDT {{ $balance }}</span></div>
            <template x-if="total > balance"><p class="rounded-md bg-amber-50 px-3 py-2 text-amber-800">Not enough balance. <a href="{{ route('dashboard.wallet') }}">Add credit</a>.</p></template>
            @error('balance')<p class="error">{{ $message }}</p>@enderror
            <button class="btn-primary w-full" :disabled="total > balance" @disabled(in_array($item->status, ['deleting', 'failed']))>Renew now</button>
        </div>
    </form>
    <form method="POST" action="{{ route('dashboard.domains.auto-renew', $item) }}" class="card h-fit">
        @csrf
        <div class="card-header"><h2 class="card-title">Auto-renew</h2></div>
        <div class="card-body space-y-3 text-sm">
            <p class="text-slate-600">When on, we renew this domain for one year on its expiry date using your balance ({{ (float) $yearlyPrice > 0 ? 'BDT '.$yearlyPrice : 'free' }}). We remind you 14, 7 and 1 day before.</p>
            <input type="hidden" name="auto_renew" value="{{ $item->auto_renew ? 0 : 1 }}">
            <p>Auto-renew is <x-badge :status="$item->auto_renew ? 'on' : 'off'">{{ $item->auto_renew ? 'On' : 'Off' }}</x-badge></p>
            <button class="{{ $item->auto_renew ? 'btn-secondary' : 'btn-primary' }}">{{ $item->auto_renew ? 'Turn off auto-renew' : 'Turn on auto-renew' }}</button>
        </div>
    </form>
</div>
@endif

{{-- ===================== ACTIVITY ===================== --}}
@if ($tab === 'activity')
<div class="card">
    <div class="card-header"><h2 class="card-title">Activity</h2></div>
    @if ($history->isEmpty())
        <x-empty title="No activity yet" />
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($history as $h)
                <li class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <span class="text-slate-800">{{ \Illuminate\Support\Str::of($h->action)->after('.')->replace('_', ' ')->ucfirst() }}</span>
                    <span class="text-xs text-slate-500">{{ $h->created_at->toDayDateTimeString() }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endif
@endsection
