@extends('layouts.webmail')
@section('title', 'Settings')
@php
    $ar = $box->setting('auto_reply', []) ?: [];
    $input = 'mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-[var(--brand)] focus:ring-[var(--brand)]';
@endphp
@section('content')
<div class="px-4 py-5 sm:px-8" x-data="{ tab: '{{ $errors->hasAny(['current_password', 'password']) ? 'security' : 'general' }}' }">
    <h1 class="text-xl font-semibold text-slate-900">Account settings</h1>
    <p class="mt-1 text-sm text-slate-500">{{ $box->address }}</p>

    <div class="mt-5 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" role="tablist">
        @foreach (['general' => 'General', 'autoreply' => 'Vacation reply', 'filters' => 'Blocked senders', 'security' => 'Password', 'account' => 'Account'] as $k => $t)
            <button type="button" role="tab" @click="tab = '{{ $k }}'" :aria-selected="tab === '{{ $k }}'"
                    :class="tab === '{{ $k }}' ? 'border-[var(--brand)] text-slate-900 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                    class="-mb-px whitespace-nowrap border-b-2 px-3 py-2">{{ $t }}</button>
        @endforeach
    </div>

    <form method="POST" action="{{ route('webmail.settings.update') }}" class="max-w-2xl" x-show="tab !== 'security' && tab !== 'account'">
        @csrf @method('PUT')
        <div x-show="tab === 'general'" class="space-y-5 py-6">
            <div>
                <label for="display_name" class="block text-sm font-medium text-slate-700">Sender name</label>
                <input id="display_name" name="display_name" maxlength="120" value="{{ old('display_name', $box->display_name) }}" class="{{ $input }}">
                <p class="mt-1 text-xs text-slate-500">Recipients see this name next to your address.</p>
            </div>
            <div>
                <label for="signature" class="block text-sm font-medium text-slate-700">Signature</label>
                <textarea id="signature" name="signature" rows="4" maxlength="2000" class="{{ $input }}">{{ old('signature', $box->signature) }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Plain text, added to the end of new messages.</p>
            </div>
            <div>
                <label for="page_size" class="block text-sm font-medium text-slate-700">Messages per page</label>
                <select id="page_size" name="page_size" class="{{ $input }} max-w-40">
                    @foreach ([25, 50, 100] as $n)<option value="{{ $n }}" @selected((int) $box->setting('page_size', 50) === $n)>{{ $n }}</option>@endforeach
                </select>
            </div>
        </div>

        <div x-show="tab === 'autoreply'" x-cloak class="space-y-5 py-6" x-data="{ on: {{ old('auto_reply_enabled', $ar['enabled'] ?? false) ? 'true' : 'false' }} }">
            <label class="flex items-start gap-3">
                <input type="hidden" name="auto_reply_enabled" value="0">
                <input type="checkbox" name="auto_reply_enabled" value="1" x-model="on" class="mt-0.5 rounded border-slate-300">
                <span><span class="block text-sm font-medium text-slate-800">Send an automatic reply</span>
                <span class="text-xs text-slate-500">Each sender gets at most one automatic reply per day. Mailing lists and other automatic messages are skipped.</span></span>
            </label>
            <div :class="!on && 'opacity-50'" class="space-y-4">
                <div>
                    <label for="auto_reply_subject" class="block text-sm font-medium text-slate-700">Subject</label>
                    <input id="auto_reply_subject" name="auto_reply_subject" maxlength="200" value="{{ old('auto_reply_subject', $ar['subject'] ?? '') }}" placeholder="Out of office" class="{{ $input }}">
                </div>
                <div>
                    <label for="auto_reply_body" class="block text-sm font-medium text-slate-700">Message</label>
                    <textarea id="auto_reply_body" name="auto_reply_body" rows="5" maxlength="5000" class="{{ $input }}">{{ old('auto_reply_body', $ar['body'] ?? '') }}</textarea>
                </div>
                <div>
                    <label for="auto_reply_until" class="block text-sm font-medium text-slate-700">Last day (optional)</label>
                    <input id="auto_reply_until" type="date" name="auto_reply_until" min="{{ now()->toDateString() }}" value="{{ old('auto_reply_until', $ar['until'] ?? '') }}" class="{{ $input }} max-w-52">
                </div>
            </div>
        </div>

        <div x-show="tab === 'filters'" x-cloak class="space-y-3 py-6">
            <label for="blocked_senders" class="block text-sm font-medium text-slate-700">Blocked senders</label>
            <textarea id="blocked_senders" name="blocked_senders" rows="8" class="{{ $input }} font-mono" placeholder="one address per line">{{ old('blocked_senders', implode("\n", $box->setting('blocked_senders', []) ?: [])) }}</textarea>
            <p class="text-xs text-slate-500">New mail from these addresses goes straight to Spam. Reporting a message as spam adds its sender here.</p>
        </div>

        <div class="border-t border-slate-100 pt-4">
            <button class="rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background: var(--brand)">Save changes</button>
        </div>
    </form>

    <form method="POST" action="{{ route('webmail.settings.password') }}" class="max-w-md space-y-4 py-6" x-show="tab === 'security'" x-cloak>
        @csrf @method('PUT')
        <div>
            <label for="current_password" class="block text-sm font-medium text-slate-700">Current password</label>
            <input id="current_password" type="password" name="current_password" required autocomplete="current-password" class="{{ $input }}">
            @error('current_password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">New password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" class="{{ $input }}">
            <p class="mt-1 text-xs text-slate-500">At least 10 characters, with letters and numbers.</p>
            @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm new password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="{{ $input }}">
        </div>
        <button class="rounded-lg px-4 py-2 text-sm font-semibold text-white" style="background: var(--brand)">Change password</button>
    </form>

    <div x-show="tab === 'account'" x-cloak class="max-w-2xl py-6">
        <dl class="grid grid-cols-1 gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">Address</dt><dd class="font-medium text-slate-900">{{ $box->address }}</dd></div>
            <div><dt class="text-slate-500">Storage</dt><dd class="font-medium text-slate-900">{{ number_format(($usedBytes ?? 0) / 1048576, 1) }} MB of {{ number_format($box->quota_mb) }} MB</dd></div>
            <div><dt class="text-slate-500">Created</dt><dd class="font-medium text-slate-900">{{ ($box->purchased_at ?? $box->created_at)?->format('M j, Y') }}</dd></div>
            <div><dt class="text-slate-500">Expires</dt><dd class="font-medium text-slate-900">{{ $box->expires_at?->format('M j, Y') ?? 'Does not expire' }}</dd></div>
            <div><dt class="text-slate-500">Last sign-in</dt><dd class="font-medium text-slate-900">{{ $box->last_login_at?->diffForHumans() ?? '—' }}</dd></div>
        </dl>
        <p class="mt-6 text-xs text-slate-500">Renewal, deletion and billing for this address are handled by the account owner in the dashboard under My Mail.</p>
    </div>
</div>
@endsection
