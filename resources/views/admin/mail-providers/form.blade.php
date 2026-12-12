@extends('layouts.admin')
@section('title', $profile->exists ? 'Edit mail provider' : 'New mail provider')
@section('content')
<x-page-header :title="$profile->exists ? $profile->name : 'New mail provider'" eyebrow="Mail" />
@php $s = $profile->settings ?? []; $records = old('records', $profile->dns_records ?? []); $records = array_pad($records, max(count($records) + 2, 5), []); @endphp
<form method="POST" action="{{ $profile->exists ? route('admin.mail-providers.update', $profile) : route('admin.mail-providers.store') }}" class="card max-w-5xl" x-data="{ driver: @js(old('driver', $profile->driver)) }">
    @csrf @if ($profile->exists) @method('PUT') @endif
    <div class="card-body space-y-6">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-field name="name" label="Name" :value="$profile->name" required />
            <div><label class="label" for="driver">Driver</label><select id="driver" name="driver" x-model="driver" class="input">@foreach ($drivers as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select></div>
            <label class="flex items-end gap-2 pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" class="checkbox" @checked($profile->is_active)> Active</label>
        </div>
        <p class="text-xs text-slate-500" x-show="driver === 'local_inbound'">Local inbound: receives mail posted by your MTA/inbound relay to <span class="font-mono">POST {{ url("/api/v1/inbound/mail") }}/{{ $profile->public_id ?? "{profile-id}" }}</span> with headers <span class="font-mono">X-Zonely-Timestamp</span> and <span class="font-mono">X-Zonely-Signature</span> = hex HMAC-SHA256 of <span class="font-mono">timestamp.body</span>. Supports temporary inboxes only.</p>
        <p class="text-xs text-slate-500" x-show="driver === 'local_mail'">Built-in mail server: email accounts are stored in this application and read through the built-in webmail. Incoming mail is posted by your MTA to <span class="font-mono">POST {{ url("/api/v1/inbound/mail") }}/{{ $profile->public_id ?? "{profile-id}" }}</span> (same signed format as local inbound). Outgoing mail uses the SMTP server set under Settings → SMTP. Enter the MX/SPF/DKIM/DMARC records your mail server actually uses below.</p>
        <p class="text-xs text-slate-500" x-show="driver === 'http_api'">HTTP API: a hosted mail provider reached over HTTPS with a bearer token. Mailboxes and forwarding are created through the provider's API.</p>
        <fieldset><legend class="label">Capabilities</legend><div class="flex flex-wrap gap-6 text-sm">
            @foreach (['temp_mail' => 'Temporary inboxes', 'mailbox' => 'Mailboxes', 'forwarding' => 'Forwarding'] as $k => $l)<label class="flex items-center gap-2"><input type="checkbox" name="capabilities[]" value="{{ $k }}" class="checkbox" @checked(in_array($k, old('capabilities', $profile->capabilities ?? [])))> {{ $l }}</label>@endforeach
        </div></fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            <div x-show="driver === 'http_api'"><x-field name="settings[base_url]" label="API base URL (https)" :value="$s['base_url'] ?? ''" /></div>
            <div x-show="driver === 'http_api'"><x-field name="api_token" label="API token" type="password" :hint="$profile->exists && ! empty($profile->credentials['api_token']) ? 'Stored. Leave empty to keep.' : null" /></div>
            <div x-show="driver === 'local_inbound' || driver === 'local_mail'"><x-field name="inbound_secret" label="Inbound signing secret" type="password" :hint="$profile->exists && ! empty($profile->credentials['inbound_secret']) ? 'Stored. Leave empty to keep; a random secret is generated if none.' : 'Min 24 characters. Generated if empty.'" /></div>
        </div>
        <div>
            <h3 class="mb-2 text-sm font-semibold">Customer connection settings</h3>
            <div class="grid gap-3 sm:grid-cols-4">
                @foreach (['imap_host' => 'IMAP host', 'imap_port' => 'IMAP port', 'smtp_host' => 'SMTP host', 'smtp_port' => 'SMTP port', 'pop_host' => 'POP3 host', 'pop_port' => 'POP3 port', 'webmail_url' => 'Webmail URL'] as $k => $l)
                    <x-field :name="'settings['.$k.']'" :label="$l" :value="$s[$k] ?? ''" />
                @endforeach
                @foreach (['imap_security' => 'IMAP security', 'smtp_security' => 'SMTP security'] as $k => $l)
                    <div><label class="label">{{ $l }}</label><select name="settings[{{ $k }}]" class="input"><option value="">—</option>@foreach (['ssl', 'starttls'] as $o)<option @selected(($s[$k] ?? '') === $o)>{{ $o }}</option>@endforeach</select></div>
                @endforeach
            </div>
        </div>
        <div>
            <h3 class="text-sm font-semibold">Required DNS records</h3>
            <p class="mb-3 text-xs text-slate-500">Copy these exactly from your mail provider's documentation or dashboard. Use <span class="font-mono">{domain}</span> where the customer's domain goes; it is the only substitution made. Leave rows empty to skip.</p>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Purpose</th><th>Type</th><th>Name</th><th>Value</th><th>Priority</th></tr></thead>
                <tbody>
                @foreach ($records as $i => $r)
                    <tr>
                        <td><select name="records[{{ $i }}][purpose]" class="input min-w-32"><option value="">—</option>@foreach (['mail_mx', 'mail_spf', 'mail_dkim', 'mail_dmarc', 'mail_verification', 'mail_other'] as $p)<option @selected(($r['purpose'] ?? '') === $p)>{{ $p }}</option>@endforeach</select></td>
                        <td><select name="records[{{ $i }}][type]" class="input min-w-24"><option value="">—</option>@foreach (['MX', 'TXT', 'CNAME', 'SRV', 'A', 'AAAA'] as $t)<option @selected(($r['type'] ?? '') === $t)>{{ $t }}</option>@endforeach</select></td>
                        <td><input name="records[{{ $i }}][name]" value="{{ $r['name'] ?? '' }}" class="input min-w-36 font-mono text-xs" placeholder="@"></td>
                        <td><input name="records[{{ $i }}][content]" value="{{ $r['content'] ?? '' }}" class="input min-w-72 font-mono text-xs"></td>
                        <td><input name="records[{{ $i }}][priority]" value="{{ $r['priority'] ?? '' }}" type="number" class="input w-24"></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('admin.mail-providers') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Save profile</button></div>
</form>
@endsection
