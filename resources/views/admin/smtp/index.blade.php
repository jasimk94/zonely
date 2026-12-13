@extends('layouts.admin')
@section('title', 'SMTP server')
@section('content')
<x-page-header title="SMTP server" eyebrow="System" subtitle="The outgoing mail server for this website: account emails, invoices, notifications and mail sent from webmail." />

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <x-stat label="Status" :value="\App\Services\Mail\SmtpSettings::isConfigured() ? 'In use' : 'Off'" :hint="\App\Services\Mail\SmtpSettings::isConfigured() ? 'Website mail is sent through this server.' : 'Website mail uses the .env mailer ('.$envMailer.'). Webmail cannot send to outside addresses.'" />
    <x-stat label="Last test" :value="$smtp['tested_at'] ? \Illuminate\Support\Carbon::parse($smtp['tested_at'])->diffForHumans() : 'Never'" :hint="$smtp['tested_at'] ? ($smtp['last_error'] ? 'Failed' : 'Succeeded') : 'Send a test after saving.'" />
    <x-stat label="Server" :value="$smtp['host'] ? $smtp['host'].':'.$smtp['port'] : '—'" :hint="strtoupper($smtp['encryption'] === 'tls' ? 'STARTTLS' : $smtp['encryption'])" />
</div>

@if ($smtp['last_error'])
    <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">Last test failed: {{ $smtp['last_error'] }}</div>
@endif

<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.smtp.update') }}" class="card lg:col-span-2" x-data="{ enc: @js(old('encryption', $smtp['encryption'])), port: @js((string) old('port', $smtp['port'])) }">
        @csrf @method('PUT')
        <div class="card-header"><h2 class="card-title">Server settings</h2></div>
        <div class="card-body space-y-5">
            <label class="flex items-start gap-3">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" class="mt-0.5 rounded border-slate-300" @checked(old('enabled', $smtp['enabled']))>
                <span><span class="block text-sm font-medium text-slate-800">Use this SMTP server</span>
                <span class="text-xs text-slate-500">When on, all website email and webmail delivery to outside addresses goes through this server.</span></span>
            </label>
            <div class="grid gap-4 sm:grid-cols-6">
                <x-field class="sm:col-span-4" name="host" label="SMTP host" :value="$smtp['host']" placeholder="smtp.example.com" autocomplete="off" />
                <div class="sm:col-span-2"><label class="label" for="port">Port</label>
                    <input id="port" name="port" type="number" min="1" max="65535" x-model="port" value="{{ old('port', $smtp['port']) }}" class="input">
                    @error('port')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
            <div>
                <span class="label">Encryption</span>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (['tls' => ['STARTTLS', 'Usually port 587', '587'], 'ssl' => ['SSL/TLS', 'Usually port 465', '465'], 'none' => ['None', 'Not recommended', '25']] as $v => [$t, $h, $p])
                        <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-3 has-[:checked]:border-brand has-[:checked]:bg-slate-50">
                            <input type="radio" name="encryption" value="{{ $v }}" x-model="enc" @checked(old('encryption', $smtp['encryption']) === $v) @change="port = '{{ $p }}'" class="mt-0.5">
                            <span><span class="block text-sm font-medium">{{ $t }}</span><span class="text-xs text-slate-500">{{ $h }}</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="username" label="Username" :value="$smtp['username']" autocomplete="off" />
                <div>
                    <x-field name="password" label="Password" type="password" autocomplete="new-password" :hint="$smtp['has_password'] ? 'Stored encrypted. Leave empty to keep it.' : 'Stored encrypted with the application key.'" />
                    @if ($smtp['has_password'])
                        <label class="mt-2 flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="clear_password" value="1" class="rounded border-slate-300"> Remove stored password</label>
                    @endif
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="from_address" label="From address" type="email" :value="$smtp['from_address']" placeholder="no-reply@yourdomain.com" />
                <x-field name="from_name" label="From name" :value="$smtp['from_name']" :placeholder="config('app.name')" />
            </div>
            <x-field class="max-w-40" name="timeout" label="Timeout (seconds)" type="number" :value="$smtp['timeout']" min="5" max="120" />
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4 sm:px-6"><button class="btn-primary">Save settings</button></div>
    </form>

    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.smtp.test') }}" class="card">
            @csrf
            <div class="card-header"><h2 class="card-title">Send test email</h2></div>
            <div class="card-body space-y-4">
                <x-field name="to" label="Send to" type="email" :value="auth()->user()->email" required />
                <button class="btn-secondary w-full" @disabled(! \App\Services\Mail\SmtpSettings::isConfigured())>Send test email</button>
                @unless (\App\Services\Mail\SmtpSettings::isConfigured())<p class="hint">Save the server with “Use this SMTP server” turned on first.</p>@endunless
            </div>
        </form>
        <div class="card card-body text-sm text-slate-600">
            <h2 class="card-title mb-2">Notes</h2>
            <ul class="list-disc space-y-1.5 pl-5">
                <li>The From address must be allowed by your SMTP provider, or messages may be rejected.</li>
                <li>Add your provider's SPF/DKIM records to the sending domain so mail is not marked as spam.</li>
                <li>Webmail sends mail between accounts on this platform directly; only outside recipients use SMTP.</li>
            </ul>
        </div>
    </div>
</div>
@endsection
