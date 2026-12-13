@extends('layouts.admin')
@section('title', 'WhatsApp & Live Chat')
@section('content')
<x-page-header title="WhatsApp & Live Chat" eyebrow="Trust & support" subtitle="Turn the contact buttons on or off and choose where they appear.">
    <x-slot:actions><a href="{{ route('admin.live-chat') }}" class="btn-secondary">Open chat console</a></x-slot:actions>
</x-page-header>
@php $chk = fn ($name, $on) => '<input type="hidden" name="'.$name.'" value="0"><input type="checkbox" name="'.$name.'" value="1" class="mt-0.5 rounded border-slate-300" '.($on ? 'checked' : '').'>'; @endphp
<form method="POST" action="{{ route('admin.live-chat.settings.update') }}" class="grid max-w-5xl gap-6 lg:grid-cols-2">
    @csrf @method('PUT')
    <div class="card">
        <div class="card-header"><h2 class="card-title">WhatsApp</h2>
            <x-switch-badge :on="$s['whatsapp_enabled'] && strlen($s['whatsapp_number']) >= 8" label="Shown" /></div>
        <div class="card-body space-y-4">
            <label class="flex items-start gap-3">{!! $chk('whatsapp_enabled', old('whatsapp_enabled', $s['whatsapp_enabled'])) !!}
                <span><span class="block text-sm font-medium">Show the WhatsApp button</span><span class="text-xs text-slate-500">Opens a WhatsApp chat with your number in a new tab.</span></span></label>
            <x-field name="whatsapp_number" label="WhatsApp number" :value="$s['whatsapp_number'] ? '+'.$s['whatsapp_number'] : ''" placeholder="+8801XXXXXXXXX" hint="International format with country code." />
            <x-field name="whatsapp_label" label="Button text" :value="$s['whatsapp_label']" maxlength="40" />
            <div><label class="label" for="whatsapp_message">Pre-filled message</label>
                <textarea id="whatsapp_message" name="whatsapp_message" rows="2" maxlength="500" class="input">{{ old('whatsapp_message', $s['whatsapp_message']) }}</textarea></div>
            @if ($u = \App\Services\Support\SupportWidgets::whatsappUrl($s))
                <p class="text-xs text-slate-500">Current link: <a href="{{ $u }}" target="_blank" rel="noopener" class="break-all font-mono underline">{{ $u }}</a></p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Live chat</h2><x-switch-badge :on="$s['chat_enabled']" label="On" /></div>
        <div class="card-body space-y-4">
            <label class="flex items-start gap-3">{!! $chk('chat_enabled', old('chat_enabled', $s['chat_enabled'])) !!}
                <span><span class="block text-sm font-medium">Turn on live chat</span><span class="text-xs text-slate-500">Visitors chat with your team from the chat bubble; replies are sent from the chat console.</span></span></label>
            <label class="flex items-start gap-3">{!! $chk('chat_guests', old('chat_guests', $s['chat_guests'])) !!}
                <span><span class="block text-sm font-medium">Allow visitors who are not signed in</span><span class="text-xs text-slate-500">Otherwise only signed-in customers can chat.</span></span></label>
            <x-field name="chat_title" label="Chat title" :value="$s['chat_title']" maxlength="60" />
            <x-field name="chat_hours" label="Availability note" :value="$s['chat_hours']" placeholder="Sat–Thu, 9am–9pm" maxlength="120" />
            <div><label class="label" for="chat_greeting">Greeting</label><textarea id="chat_greeting" name="chat_greeting" rows="2" maxlength="500" class="input">{{ old('chat_greeting', $s['chat_greeting']) }}</textarea></div>
            <div><label class="label" for="chat_offline_message">Note under the greeting</label><textarea id="chat_offline_message" name="chat_offline_message" rows="2" maxlength="500" class="input">{{ old('chat_offline_message', $s['chat_offline_message']) }}</textarea></div>
        </div>
    </div>

    <div class="card lg:col-span-2">
        <div class="card-header"><h2 class="card-title">Where the buttons appear</h2></div>
        <div class="card-body grid gap-4 sm:grid-cols-3">
            <label class="flex items-start gap-3">{!! $chk('show_public', old('show_public', $s['show_public'])) !!}<span class="text-sm">Public website</span></label>
            <label class="flex items-start gap-3">{!! $chk('show_dashboard', old('show_dashboard', $s['show_dashboard'])) !!}<span class="text-sm">Customer dashboard</span></label>
            <div><label class="label" for="position">Screen corner</label>
                <select id="position" name="position" class="input"><option value="right" @selected($s['position'] === 'right')>Bottom right</option><option value="left" @selected($s['position'] === 'left')>Bottom left</option></select></div>
        </div>
        <div class="flex justify-end border-t border-slate-100 px-5 py-4 sm:px-6"><button class="btn-primary">Save settings</button></div>
    </div>
</form>
@endsection
