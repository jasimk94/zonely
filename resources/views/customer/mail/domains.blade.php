@extends('layouts.app')
@section('title', 'Mail domains')
@section('content')
<x-page-header title="Mail domains" eyebrow="Mail" subtitle="Domains where mail service is enabled and available to your plan." />
@if ($domains->isEmpty())
    <div class="card"><x-empty title="No mail domains available" text="Mail service isn't enabled on any domain available to you." /></div>
@else
    <div class="card"><div class="table-wrap"><table class="table" data-stack>
        <thead><tr><th>Domain</th><th>Available for you</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @foreach ($domains as $d)
            <tr>
                <td data-label="Domain" class="font-mono font-medium">@ {{ $d->displayName() }}</td>
                <td data-label="Available"><div class="flex flex-wrap gap-1.5">
                    <x-switch-badge :on="in_array('temp_mail', $d->mail_products, true)" label="Temporary inbox" />
                    <x-switch-badge :on="in_array('mailbox', $d->mail_products, true)" label="Mailbox" />
                    <x-switch-badge :on="in_array('forwarding', $d->mail_products, true)" label="Forwarding" />
                </div></td>
                <td class="text-right whitespace-nowrap">
                    @if (in_array('temp_mail', $d->mail_products, true))<a href="{{ route('dashboard.mail.temp.create', ['domain' => $d->public_id]) }}" class="btn-ghost btn-sm">Temp inbox</a>@endif
                    @if (array_intersect(['mailbox', 'forwarding'], $d->mail_products))<a href="{{ route('dashboard.mail.mailboxes.create', ['domain' => $d->public_id]) }}" class="btn-ghost btn-sm">Mailbox</a>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div></div>
@endif
@endsection
