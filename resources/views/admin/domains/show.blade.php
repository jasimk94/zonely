@extends('layouts.admin')
@section('title', $domain->name)
@section('content')
@php $c = $domain->capabilities; @endphp
<x-page-header :title="$domain->displayName()" eyebrow="Domain" :subtitle="ucfirst($domain->ownership).' domain · '.($domain->dns_mode === 'cloudflare' ? 'Cloudflare DNS' : 'Manual DNS').($domain->zone ? ' ('.$domain->zone->name.')' : '')">
    <x-slot:actions>
        <x-badge :status="$domain->status" />
        @if ($domain->status !== 'archived')
            <form method="POST" action="{{ route('admin.domains.archive', $domain) }}" data-confirm="Archive this domain? Existing subdomains and mailboxes are kept; no new resources can be created.">@csrf<button class="btn-ghost btn-sm text-rose-600">Archive</button></form>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="mb-6 grid gap-4 sm:grid-cols-4">
    <x-stat label="Active subdomains" :value="$stats['subdomains'].($domain->max_subdomains ? ' / '.$domain->max_subdomains : '')" />
    <x-stat label="Mailboxes" :value="$stats['mailboxes'].($domain->max_mailboxes ? ' / '.$domain->max_mailboxes : '')" />
    <x-stat label="Temp inboxes" :value="$stats['temp_inboxes']" />
    <x-stat label="Ownership" :value="ucfirst($domain->verification_status)" />
</div>

@php $health = \App\Services\Domains\DomainHealthService::cached($domain); $ns = $domain->zone?->name_servers ?? []; @endphp
<div class="card mb-6">
    <div class="card-header">
        <div>
            <h2 class="card-title">Cloudflare &amp; nameservers</h2>
            <p class="text-xs text-slate-500">
                @if ($domain->zone) Zone {{ $domain->zone->name }} · <x-badge :status="$domain->zone->status" /> · synced {{ $domain->zone->last_synced_at?->diffForHumans() ?? 'never' }}
                @else Not linked to Cloudflare. @endif
            </p>
        </div>
        <form method="POST" action="{{ route('admin.domains.test', $domain) }}">@csrf<button class="btn-primary btn-sm">Test domain</button></form>
    </div>
    <div class="grid gap-6 p-6 lg:grid-cols-2">
        <div>
            <h3 class="mb-2 text-sm font-semibold">Nameservers to set at the registrar</h3>
            @if ($domain->zone && (config('services.cloudflare.driver') === 'fake' || str_starts_with((string) $domain->zone->zone_id, 'local-')))
                <p class="mb-2 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">These are <strong>test-mode</strong> nameservers, not your real Cloudflare ones. Switch to Real on the <a href="{{ route('admin.cloudflare') }}" class="underline">Cloudflare page</a>, then click “Test domain”: the real zone and its nameservers replace these.</p>
            @endif
            @if ($ns)
                <ul class="space-y-1.5">@foreach ($ns as $n)<li class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm" x-data="{ c: false }"><span>{{ $n }}</span><button type="button" class="text-xs text-brand" @click="navigator.clipboard.writeText('{{ $n }}'); c = true; setTimeout(() => c = false, 1500)" x-text="c ? 'Copied' : 'Copy'">Copy</button></li>@endforeach</ul>
                <p class="mt-2 text-xs text-slate-500">{{ $domain->zone?->isActive() ? 'The zone is active: these nameservers are in use.' : 'Cloudflare activates the zone once these are set at the registrar (can take up to 24 hours). Click “Test domain” to check.' }} Editing DNS records here never changes the registrar's nameservers.</p>
            @else
                <p class="text-sm text-slate-500">No Cloudflare nameservers yet.</p>
            @endif
        </div>
        <div>
            <h3 class="mb-2 text-sm font-semibold">Last test @if ($health)<span class="font-normal text-slate-500">· {{ \Illuminate\Support\Carbon::parse($health['at'])->diffForHumans() }}</span>@endif</h3>
            @if ($health)
                <ul class="space-y-2 text-sm">
                    @foreach ($health['checks'] as $chk)
                        <li class="flex gap-2">
                            <span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white {{ ['ok' => 'bg-emerald-500', 'warn' => 'bg-amber-500', 'fail' => 'bg-rose-500', 'info' => 'bg-slate-400'][$chk['status']] }}">{{ ['ok' => '✓', 'warn' => '!', 'fail' => '✕', 'info' => 'i'][$chk['status']] }}</span>
                            <span><strong>{{ $chk['label'] }}:</strong> <span class="text-slate-600">{{ $chk['detail'] }}</span></span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-slate-500">Not tested yet. “Test domain” checks the Cloudflare zone, the nameservers, the Domain service and the mail path.</p>
            @endif
        </div>
    </div>
</div>

{{-- Independent service switches (spec §5) --}}
<div class="mb-6 grid gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.domains.capabilities', $domain) }}" class="card" x-data="{ on: {{ $c->subdomain_enabled ? 'true' : 'false' }}, was: {{ $c->subdomain_enabled ? 'true' : 'false' }}, policy: '{{ $c->subdomain_off_policy }}' }">
        @csrf @method('PUT')
        <input type="hidden" name="subdomain_enabled_present" value="1">
        <div class="card-header"><div><h2 class="card-title">Domain service</h2><p class="text-xs text-slate-500">Controls whether customers can register domains (e.g. name.{{ $domain->name }}) here.</p></div>
            <label class="relative inline-flex cursor-pointer items-center"><input type="hidden" name="subdomain_enabled" value="0"><input type="checkbox" name="subdomain_enabled" value="1" x-model="on" class="peer sr-only"><span class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-emerald-500 after:absolute after:left-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span><span class="ml-2 text-sm font-semibold" x-text="on ? 'ON' : 'OFF'"></span></label>
        </div>
        <div class="space-y-3 p-6 text-sm">
            <div x-show="was && !on" x-cloak class="space-y-3 rounded-lg bg-amber-50 p-4">
                <p class="text-amber-800">{{ $stats['subdomains'] }} existing customer domain(s). What should happen to them?</p>
                <select name="subdomain_off_policy" x-model="policy" class="input">
                    <option value="keep_active">Keep active (no new ones)</option>
                    <option value="read_only">Read-only (no edits)</option>
                    <option value="suspend">Suspend (remove DNS, keep records)</option>
                    <option value="migrate">Migrate to another domain</option>
                </select>
                <select name="migrate_to_domain_id" x-show="policy === 'migrate'" class="input"><option value="">Choose target domain…</option>@foreach ($otherDomains as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
                <p class="text-xs text-amber-700">Mail on this domain is not affected. Nothing is deleted.</p>
            </div>
            <p class="text-xs text-slate-500">Mail on this domain is controlled separately.</p>
            <div class="flex justify-end"><button class="btn-primary btn-sm" @click="if (was && !on && !confirm('Turn off Domain service on {{ $domain->name }}?')) $event.preventDefault()">Save domain switch</button></div>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.domains.capabilities', $domain) }}" class="card" x-data="{ on: {{ $c->mail_enabled ? 'true' : 'false' }}, was: {{ $c->mail_enabled ? 'true' : 'false' }} }">
        @csrf @method('PUT')
        @foreach (['mail_enabled', 'temp_mail_enabled', 'mailbox_enabled', 'forwarding_enabled'] as $f)<input type="hidden" name="{{ $f }}_present" value="1">@endforeach
        <div class="card-header"><div><h2 class="card-title">Mail service</h2><p class="text-xs text-slate-500">Controls temp inboxes, mailboxes and forwarding here.</p></div>
            <label class="relative inline-flex cursor-pointer items-center"><input type="hidden" name="mail_enabled" value="0"><input type="checkbox" name="mail_enabled" value="1" x-model="on" class="peer sr-only"><span class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-emerald-500 after:absolute after:left-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span><span class="ml-2 text-sm font-semibold" x-text="on ? 'ON' : 'OFF'"></span></label>
        </div>
        <div class="space-y-3 p-6 text-sm">
            <div class="grid gap-2 sm:grid-cols-3" :class="!on && 'opacity-50'">
                @foreach (['temp_mail_enabled' => 'Temporary inboxes', 'mailbox_enabled' => 'Mailboxes', 'forwarding_enabled' => 'Forwarding'] as $f => $l)
                    <label class="flex items-center gap-2"><input type="hidden" name="{{ $f }}" value="0"><input type="checkbox" name="{{ $f }}" value="1" class="checkbox" @checked($c->$f)> {{ $l }}</label>
                @endforeach
            </div>
            <div x-show="was && !on" x-cloak class="space-y-3 rounded-lg bg-amber-50 p-4">
                <p class="text-amber-800">{{ $stats['mailboxes'] }} mailbox(es), {{ $stats['temp_inboxes'] }} temp inbox(es). What should happen to mailboxes?</p>
                <select name="mail_off_policy" class="input">
                    @foreach (['keep_active' => 'Keep active (no new ones)', 'read_only' => 'Read-only', 'suspend' => 'Suspend'] as $v => $l)<option value="{{ $v }}" @selected($c->mail_off_policy === $v)>{{ $l }}</option>@endforeach
                </select>
                <p class="text-xs text-amber-700">Customer domains here are not affected. Nothing is deleted.</p>
            </div>
            @if (! $domain->mailDomain)<p class="text-xs text-amber-700">No mail provider configured yet — customers won't see this domain for mail until one is set below.</p>@endif
            <div class="flex justify-end"><button class="btn-primary btn-sm" @click="if (was && !on && !confirm('Turn off Mail service on {{ $domain->name }}?')) $event.preventDefault()">Save mail switches</button></div>
        </div>
    </form>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <form method="POST" action="{{ route('admin.domains.pricing', $domain) }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><div><h2 class="card-title">Pricing</h2><p class="text-xs text-slate-500">Charged from the customer's balance per year. Leave empty for no charge (plan limits still apply).</p></div></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <x-field name="domain_price_yearly" label="Domain price per year (BDT)" type="number" step="0.01" min="0" max="1000000" :value="(float) $c->domain_price_yearly > 0 ? $c->domain_price_yearly : null" placeholder="Free" />
                <x-field name="mailbox_price_yearly" label="Email account price per year (BDT)" type="number" step="0.01" min="0" max="1000000" :value="(float) $c->mailbox_price_yearly > 0 ? $c->mailbox_price_yearly : null" placeholder="Free" />
            </div>
            <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Save pricing</button></div>
        </form>

        <form method="POST" action="{{ route('admin.domains.update', $domain) }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">Settings</h2></div>
            <div class="card-body">@include('admin.domains._settings')</div>
            <div class="flex justify-end border-t border-slate-100 px-6 py-4"><button class="btn-primary">Save settings</button></div>
        </form>

        <div class="card">
            @php $md = $domain->mailDomain; $routing = $md?->routing_status ?? 'none'; @endphp
            <div class="card-header"><h2 class="card-title">Mail (built-in server)</h2>
                @if ($md)<x-badge :status="$routing === 'none' ? 'pending' : $routing">{{ ['active' => 'Receiving mail', 'pending' => 'Setting up', 'failed' => 'Setup failed', 'none' => 'Not set up'][$routing] ?? $routing }}</x-badge>@endif
            </div>
            <div class="space-y-3 p-6 text-sm">
                @if (! $domain->capabilities?->mail_enabled)
                    <p class="text-slate-500">Mail is off. Turn on the <strong>Mail</strong> switch in Settings above; Cloudflare Email Routing is then set up automatically and customers can buy email accounts on this domain.</p>
                @else
                    <p class="text-slate-600">Every address <span class="font-mono">{{ '@'.$domain->name }}</span> is routed by Cloudflare to the built-in mail server.</p>
                    @if (! $domain->zone)<p class="rounded bg-amber-50 px-3 py-2 text-xs text-amber-800">This domain is not linked to a Cloudflare zone. Connect Cloudflare and sync domains first.</p>@endif
                    @if ($md?->routing_error)<p class="rounded bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $md->routing_error }}</p>@endif
                    <form method="POST" action="{{ route('admin.domains.mail', $domain) }}">@csrf<button class="btn-secondary btn-sm">{{ $md ? 'Run mail setup again' : 'Set up mail' }}</button></form>
                @endif
            </div>
            @if ($domain->mailDomain)
                @if ($domain->mailDomain->last_error)<p class="mx-6 mb-4 rounded bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $domain->mailDomain->last_error }}</p>@endif
                @if (empty($mailRecords))
                    <p class="px-6 pb-5 text-xs text-slate-500">MX and SPF are managed by Cloudflare Email Routing. Extra sending records (DKIM, DMARC) can be added under <a href="{{ route('admin.mail-server') }}" class="font-medium text-brand hover:underline">Mail server</a>.</p>
                @else
                    <div class="table-wrap border-t border-slate-100"><table class="table" data-stack>
                        <thead><tr><th>Purpose</th><th>Type</th><th>Name</th><th>Value</th><th>Published</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">@foreach ($mailRecords as $r)
                            <tr><td data-label="Purpose">{{ str_replace('mail_', '', $r['purpose']) }}</td><td data-label="Type" class="font-mono">{{ $r['type'] }}</td><td data-label="Name" class="font-mono text-xs">{{ $r['name'] }}</td><td data-label="Value" class="max-w-xs truncate font-mono text-xs" title="{{ $r['content'] }}">{{ $r['priority'] !== null ? $r['priority'].' ' : '' }}{{ $r['content'] }}</td><td data-label="Published"><x-badge :status="$r['published'] ? 'active' : ($r['error'] ? 'failed' : 'pending')" /></td></tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
                <div class="flex gap-2 border-t border-slate-100 px-6 py-3">
                    @if ($domain->zone)<form method="POST" action="{{ route('admin.domains.mail.publish', $domain) }}">@csrf<button class="btn-secondary btn-sm">Publish records</button></form>@endif
                    <form method="POST" action="{{ route('admin.domains.mail.check', $domain) }}">@csrf<button class="btn-secondary btn-sm">Check public DNS</button></form>
                </div>
            @endif
        </div>
    </div>

    <div class="space-y-6">
        <div class="card card-body space-y-3 text-sm">
            <h2 class="card-title">Ownership</h2>
            <p><x-badge :status="$domain->verification_status" /> {{ $domain->verified_at ? 'since '.$domain->verified_at->toFormattedDateString() : '' }}</p>
            @if ($verification && ! $domain->isVerified())<p class="break-all text-xs text-slate-500">TXT <span class="font-mono">{{ $verification->record_name }}</span> = <span class="font-mono">{{ $verification->token }}</span></p>@endif
            @unless ($domain->isVerified())
                <form method="POST" action="{{ route('admin.domains.verify', $domain) }}">@csrf<button class="btn-secondary btn-sm w-full">Check TXT record</button></form>
                <form method="POST" action="{{ route('admin.domains.verify', $domain) }}" class="space-y-2">@csrf<input type="hidden" name="manual" value="1"><input name="reason" class="input" placeholder="Reason for manual verification" required><button class="btn-ghost btn-sm w-full">Mark verified manually</button></form>
            @endunless
        </div>
        <form method="POST" action="{{ route('admin.domains.destroy', $domain) }}" class="card card-body space-y-3 border-rose-200 text-sm" x-data="{ typed: '' }">
            @csrf @method('DELETE')
            <h2 class="card-title text-rose-700">Delete domain</h2>
            <p class="text-slate-600">Removes {{ $domain->name }} from the platform. {{ $stats['subdomains'] }} customer domain(s) and {{ $stats['mailboxes'] }} email account(s) on it will be <strong>suspended</strong> (kept, not erased).</p>
            @if ($domain->zone)<label class="flex items-start gap-2"><input type="checkbox" name="delete_zone" value="1" class="checkbox mt-0.5"> <span>Also delete the zone from Cloudflare (removes all its DNS records there)</span></label>@endif
            <label class="label" for="confirm-delete">Type <span class="font-mono">{{ $domain->name }}</span> to confirm</label>
            <input id="confirm-delete" name="confirm" x-model="typed" class="input font-mono" autocomplete="off" required>
            <button class="btn-danger w-full" :disabled="typed !== @js($domain->name)">Delete domain</button>
        </form>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Change history</h2></div>
            <ul class="max-h-[32rem] divide-y divide-slate-100 overflow-y-auto">
                @forelse ($history as $h)
                    <li class="px-5 py-2.5 text-xs"><p class="font-mono text-slate-700">{{ $h->action }}</p><p class="text-slate-500">{{ $h->actor?->name ?? 'system' }} · {{ $h->created_at->toDayDateTimeString() }}</p></li>
                @empty
                    <li class="px-5 py-4 text-sm text-slate-500">No changes recorded.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
