@extends('layouts.app')
@section('title', 'Mail DNS status')
@section('content')
<x-page-header title="Mail DNS status" eyebrow="Mail" subtitle="MX, SPF, DKIM and DMARC for mail domains you use. The exact records come from the configured mail provider." />
@forelse ($domains as $row)
    @php $d = $row['domain']; $md = $d->mailDomain; @endphp
    <div class="card mb-6">
        <div class="card-header">
            <div><h2 class="card-title font-mono">{{ $d->displayName() }}</h2><p class="text-xs text-slate-500">{{ $row['owned'] ? 'Your domain' : 'Platform domain' }} · checked {{ $md->dns_checked_at?->diffForHumans() ?? 'never' }}</p></div>
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach (['mx', 'spf', 'dkim', 'dmarc'] as $k)<x-badge :status="$md->{$k.'_status'}">{{ strtoupper($k) }}: {{ str_replace('_', ' ', $md->{$k.'_status'}) }}</x-badge>@endforeach
                @if ($row['owned'])<form method="POST" action="{{ route('dashboard.mail.dns.check', $d) }}">@csrf<button class="btn-secondary btn-sm">Re-check</button></form>@endif
            </div>
        </div>
        @if ($row['owned'])
            @if (empty($row['records']))
                <p class="px-6 py-5 text-sm text-slate-500">The mail provider has not supplied DNS records for this domain yet. Contact support.</p>
            @else
                <div class="table-wrap"><table class="table" data-stack>
                    <thead><tr><th>Purpose</th><th>Type</th><th>Name</th><th>Value</th><th>Published</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach ($row['records'] as $r)
                        <tr>
                            <td data-label="Purpose">{{ strtoupper(str_replace('mail_', '', $r['purpose'])) }}</td>
                            <td data-label="Type" class="font-mono">{{ $r['type'] }}</td>
                            <td data-label="Name" class="font-mono text-xs">{{ $r['name'] }}</td>
                            <td data-label="Value" class="max-w-md"><div class="flex items-center gap-2"><span class="truncate font-mono text-xs" title="{{ $r['content'] }}">@if ($r['priority'] !== null){{ $r['priority'] }} @endif{{ $r['content'] }}</span><button type="button" class="btn-ghost btn-sm shrink-0" data-copy="{{ $r['content'] }}">Copy</button></div></td>
                            <td data-label="Published">@if ($d->dns_mode === 'cloudflare')<x-badge :status="$r['published'] ? 'active' : 'pending'" />@else<span class="text-xs text-slate-500">Add manually</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                @if ($d->dns_mode === 'manual')<p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">Your domain uses manual DNS: add these records at your DNS host, then click Re-check.</p>@endif
            @endif
        @else
            <p class="px-6 py-4 text-sm text-slate-500">This domain's mail DNS is managed by the platform.</p>
        @endif
    </div>
@empty
    <div class="card"><x-empty title="No mail domains in use" text="Once you create a mailbox, the mail DNS status of its domain appears here." /></div>
@endforelse
@endsection
