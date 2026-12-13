@extends('layouts.admin')
@section('title', 'bKash payment API')
@section('content')
<x-page-header title="bKash payment API" eyebrow="System" subtitle="Credentials for bKash Tokenized Checkout or Checkout (popup). Customers pay with bKash for wallet top-ups, domains, email and plans." />

@php
    $sourceLabel = ['admin' => 'bKash ('.($bkash['mode'] === 'live' ? 'Live' : 'Sandbox').')', 'env' => 'bKash (.env file)', 'simulator' => 'Test simulator'][$source];
    $sourceHint = ['admin' => 'Payments use the credentials on this page.', 'env' => 'Payments use the BKASH_* values from the .env file. Turn on below to manage them here.', 'simulator' => 'No real money moves. Turn on below to take real bKash payments.'][$source];
@endphp
<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-stat label="Payments go to" :value="$sourceLabel" :hint="$sourceHint" />
    <x-stat label="Last test" :value="$bkash['tested_at'] ? \Illuminate\Support\Carbon::parse($bkash['tested_at'])->diffForHumans() : 'Never'" :hint="$bkash['tested_at'] ? ($bkash['last_error'] ? 'Failed' : 'Succeeded') : 'Test after saving.'" />
    <x-stat label="Mode" :value="$bkash['mode'] === 'live' ? 'Live' : 'Sandbox'" :hint="$bkash['mode'] === 'live' ? 'Real payments' : 'Test payments with bKash sandbox wallets'" />
</div>

@if ($bkash['last_error'])
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Last test failed: {{ $bkash['last_error'] }}</div>
@endif
@error('test')<div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $message }}</div>@enderror

<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.bkash.update') }}" class="card lg:col-span-2" x-data="{ mode: @js(old('mode', $bkash['mode'])), product: @js(old('product', $bkash['product'])), urls: @js($productBaseUrls), adv: {{ $bkash['base_url'] ? 'true' : 'false' }} }">
        @csrf @method('PUT')
        <div class="card-header"><h2 class="card-title">API credentials</h2></div>
        <div class="card-body space-y-5">
            <label class="flex items-start gap-3">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" class="mt-0.5 rounded border-slate-300" @checked(old('enabled', $bkash['enabled']))>
                <span><span class="block text-sm font-medium text-slate-800">Take payments with these bKash credentials</span>
                <span class="text-xs text-slate-500">When on, every bKash payment uses the values below instead of the .env file.</span></span>
            </label>
            <div>
                <span class="label">bKash API product</span>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($products as $v => [$t, $h])
                        <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-slate-50">
                            <input type="radio" name="product" value="{{ $v }}" x-model="product" @checked(old('product', $bkash['product']) === $v) class="mt-0.5">
                            <span><span class="block text-sm font-medium">{{ $t }}</span><span class="text-xs text-slate-500">{{ $h }}</span></span>
                        </label>
                    @endforeach
                </div>
                <p class="hint">Pick the product bKash enabled for your merchant account. The credentials are different for each product.</p>
                @error('product')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <span class="label">Mode</span>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (['sandbox' => ['Sandbox', 'Testing with bKash test wallets'], 'live' => ['Live', 'Real customer payments']] as $v => [$t, $h])
                        <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-slate-50">
                            <input type="radio" name="mode" value="{{ $v }}" x-model="mode" @checked(old('mode', $bkash['mode']) === $v) class="mt-0.5">
                            <span><span class="block text-sm font-medium">{{ $t }}</span><span class="text-xs text-slate-500">{{ $h }}</span><span class="mt-1 block break-all font-mono text-[11px] text-slate-400" x-text="urls[product]['{{ $v }}']">{{ $productBaseUrls[old('product', $bkash['product'])][$v] }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('mode')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="app_key" label="App key" :value="$bkash['app_key']" autocomplete="off" />
                <x-field name="app_secret" label="App secret" type="password" autocomplete="new-password" :hint="$bkash['has_app_secret'] ? 'Stored encrypted. Leave empty to keep it.' : 'Stored encrypted.'" />
                <x-field name="username" label="Username" :value="$bkash['username']" autocomplete="off" />
                <x-field name="password" label="Password" type="password" autocomplete="new-password" :hint="$bkash['has_password'] ? 'Stored encrypted. Leave empty to keep it.' : 'Stored encrypted.'" />
            </div>
            <div>
                <button type="button" class="text-xs font-medium text-slate-600 hover:text-slate-900" @click="adv = !adv" x-text="adv ? 'Hide advanced' : 'Advanced: custom API base URL'"></button>
                <div x-show="adv" x-cloak class="mt-3">
                    <x-field name="base_url" label="API base URL (optional)" :value="$bkash['base_url']" placeholder="Leave empty to use the standard URL for the chosen mode" hint="Only if bKash gives you a different API version or URL." />
                </div>
            </div>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4 sm:px-6"><button class="btn-primary">Save settings</button></div>
    </form>

    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.bkash.test') }}" class="card">
            @csrf
            <div class="card-header"><h2 class="card-title">Test connection</h2></div>
            <div class="card-body space-y-3">
                <p class="text-sm text-slate-600">Asks bKash for a login token with the saved credentials. No payment is made.</p>
                <button class="btn-secondary w-full" @disabled(! \App\Services\Payments\BkashSettings::isComplete())>Test connection</button>
                @unless (\App\Services\Payments\BkashSettings::isComplete())<p class="hint">Save all four credentials first.</p>@endunless
            </div>
        </form>
        <div class="card card-body space-y-2 text-sm text-slate-600">
            <h2 class="card-title">Notes</h2>
            <ul class="list-disc space-y-1.5 pl-5">
                <li>Get the app key, app secret, username and password from bKash merchant onboarding (sandbox first, then live).</li>
                <li>Callback URL (sent to bKash automatically):<br><span class="break-all font-mono text-xs">{{ $callbackUrl }}</span></li>
                <li>Every payment is verified with bKash server-to-server before a wallet or order is credited.</li>
                <li>Secrets are encrypted with the application key. Keep a backup of APP_KEY.</li>
            </ul>
        </div>
    </div>
</div>
@endsection
