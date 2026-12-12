{{-- Shared domain settings fields. Optional $domain. --}}
@php $d = $domain ?? null; @endphp
<div class="grid gap-4 sm:grid-cols-2">
    @unless ($d)<x-field name="name" label="Domain name" required placeholder="example.com" hint="Internationalized names are converted to punycode." class="sm:col-span-2" />@endunless
    <div><label class="label" for="cloudflare_zone_id">Cloudflare zone</label><select id="cloudflare_zone_id" name="cloudflare_zone_id" class="input"><option value="">— none (manual DNS) —</option>@foreach ($zones as $z)<option value="{{ $z->id }}" @selected(old('cloudflare_zone_id', $d?->cloudflare_zone_id) == $z->id)>{{ $z->name }} ({{ $z->connection->name }}, {{ $z->status }})</option>@endforeach</select></div>
    <div><label class="label" for="tenant_id">Tenant</label><select id="tenant_id" name="tenant_id" class="input"><option value="">Platform (all tenants)</option>@foreach ($tenants as $t)<option value="{{ $t->id }}" @selected(old('tenant_id', $d?->tenant_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
    @if ($d)<div><label class="label" for="status">Status</label><select id="status" name="status" class="input">@foreach (\App\Models\Domain::STATUSES as $s)<option @selected(old('status', $d->status) === $s)>{{ $s }}</option>@endforeach</select></div>@endif
    <x-field name="tagline" label="Public tagline" :value="$d?->parentDomain?->tagline" />
</div>
<h3 class="mt-6 mb-3 text-sm font-semibold text-slate-900">Subdomain defaults</h3>
<div class="grid gap-4 sm:grid-cols-4">
    <div><label class="label" for="subdomain_record_type">Record type</label><select id="subdomain_record_type" name="subdomain_record_type" class="input">@foreach (['CNAME', 'A', 'AAAA'] as $t)<option @selected(old('subdomain_record_type', $d?->subdomain_record_type ?? 'CNAME') === $t)>{{ $t }}</option>@endforeach</select></div>
    <x-field name="subdomain_default_target" label="Default target" :value="$d?->subdomain_default_target" class="sm:col-span-2" placeholder="edge.example.net" />
    <div><label class="label" for="subdomain_ttl">TTL</label><select id="subdomain_ttl" name="subdomain_ttl" class="input">@foreach ([1 => 'Auto', 300 => '5 min', 3600 => '1 hour', 86400 => '1 day'] as $v => $l)<option value="{{ $v }}" @selected((int) old('subdomain_ttl', $d?->subdomain_ttl ?? 1) === $v)>{{ $l }}</option>@endforeach</select></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="subdomain_proxied" value="0"><input type="checkbox" name="subdomain_proxied" value="1" class="checkbox" @checked(old('subdomain_proxied', $d?->subdomain_proxied))> Cloudflare proxy</label>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="allow_custom_target" value="0"><input type="checkbox" name="allow_custom_target" value="1" class="checkbox" @checked(old('allow_custom_target', $d?->allow_custom_target))> Allow customer targets</label>
    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="customer_creation_enabled" value="0"><input type="checkbox" name="customer_creation_enabled" value="1" class="checkbox" @checked(old('customer_creation_enabled', $d?->customer_creation_enabled ?? true))> Customers may create new resources</label>
</div>
<h3 class="mt-6 mb-3 text-sm font-semibold text-slate-900">Limits <span class="font-normal text-slate-500">(empty = unlimited)</span></h3>
<div class="grid gap-4 sm:grid-cols-3">
    @foreach (['max_subdomains' => 'Max subdomains (domain)', 'per_user_subdomain_limit' => 'Subdomains per user', 'per_tenant_subdomain_limit' => 'Subdomains per tenant', 'max_mailboxes' => 'Max mailboxes (domain)', 'per_user_mailbox_limit' => 'Mailboxes per user', 'per_tenant_mailbox_limit' => 'Mailboxes per tenant'] as $f => $l)
        <x-field :name="$f" :label="$l" type="number" min="0" :value="$d?->$f" />
    @endforeach
</div>
<div class="mt-4 grid gap-4 sm:grid-cols-2">
    <div><label class="label" for="reserved_labels">Extra reserved names</label><textarea id="reserved_labels" name="reserved_labels" rows="3" class="input font-mono text-xs" placeholder="one per line">{{ old('reserved_labels', implode("\n", $d?->reserved_labels ?? [])) }}</textarea><p class="hint">Added to the global reserved list (admin, www, mail, …).</p></div>
    <div><label class="label" for="plan_ids">Available to plans</label><select id="plan_ids" name="plan_ids[]" multiple class="input h-24">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected(in_array($p->id, old('plan_ids', $d?->plans->pluck('id')->all() ?? [])))>{{ $p->name }}</option>@endforeach</select><p class="hint">None selected = all plans.</p></div>
    <div class="sm:col-span-2"><label class="label" for="notes">Internal notes</label><textarea id="notes" name="notes" rows="2" class="input">{{ old('notes', $d?->notes) }}</textarea></div>
</div>
