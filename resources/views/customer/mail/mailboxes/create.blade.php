@extends('layouts.app')
@section('title', 'New mailbox')
@section('content')
<x-page-header title="New mailbox" eyebrow="Mail" />
@if ($domains->isEmpty())
    <div class="card"><x-empty title="Mailboxes unavailable" text="No domain currently offers mailboxes for your plan, or you've reached your mailbox limit."><a href="{{ route('dashboard.billing.plans') }}" class="btn-secondary btn-sm">View plans</a></x-empty></div>
@else
@php $opts = $domains->map(fn ($d) => ['id' => $d->public_id, 'name' => $d->displayName(), 'products' => $d->mail_products])->values(); @endphp
<form method="POST" action="{{ route('dashboard.mail.mailboxes.store') }}" class="card max-w-2xl"
      x-data="{ domains: @js($opts), domain: @js(old('domain', $selected ?? $opts[0]['id'])), type: @js(old('type', 'mailbox')), get d() { return this.domains.find(x => x.id === this.domain) || this.domains[0] } }">
    @csrf
    <div class="card-body space-y-5">
        <div>
            <label class="label" for="local_part">Address</label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input id="local_part" name="local_part" class="input font-mono sm:flex-1" value="{{ old('local_part') }}" required maxlength="64" placeholder="hello">
                <select name="domain" x-model="domain" class="input font-mono sm:w-64" aria-label="Domain"><template x-for="o in domains" :key="o.id"><option :value="o.id" x-text="'@' + o.name" :selected="o.id === domain"></option></template></select>
            </div>
            @error('local_part')<p class="error">{{ $message }}</p>@enderror @error('domain')<p class="error">{{ $message }}</p>@enderror
        </div>
        <fieldset>
            <legend class="label">Type</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="flex cursor-pointer gap-3 rounded-lg border border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-brand/5" :class="!d.products.includes('mailbox') && 'opacity-40 pointer-events-none'"><input type="radio" name="type" value="mailbox" x-model="type" class="mt-1"><span><span class="block text-sm font-medium">Mailbox</span><span class="text-xs text-slate-500">Full inbox with IMAP/SMTP access.</span></span></label>
                <label class="flex cursor-pointer gap-3 rounded-lg border border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-brand/5" :class="!d.products.includes('forwarding') && 'opacity-40 pointer-events-none'"><input type="radio" name="type" value="forwarding" x-model="type" class="mt-1"><span><span class="block text-sm font-medium">Forwarding</span><span class="text-xs text-slate-500">Forward mail to an existing address.</span></span></label>
            </div>
            @error('type')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        <div x-show="type === 'forwarding'" x-cloak><x-field name="forward_to" label="Forward to" type="email" placeholder="you@example.net" /></div>
        <p x-show="type === 'mailbox'" class="text-sm text-slate-500">A strong password is generated and shown once after creation.</p>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('dashboard.mail.mailboxes') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Create</button></div>
</form>
@endif
@endsection
