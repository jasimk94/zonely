@props(['status'])
@php
    $map = [
        'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', 'ok' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'verified' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', 'paid' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'completed' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', 'processed' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'trialing' => 'bg-sky-50 text-sky-700 ring-sky-600/20', 'on' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'pending' => 'bg-amber-50 text-amber-700 ring-amber-600/20', 'initiated' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'deleting' => 'bg-amber-50 text-amber-700 ring-amber-600/20', 'awaiting_staff' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'past_due' => 'bg-amber-50 text-amber-700 ring-amber-600/20', 'grace_period' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'investigating' => 'bg-amber-50 text-amber-700 ring-amber-600/20', 'open' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'verification_required' => 'bg-violet-50 text-violet-700 ring-violet-600/20', 'unpaid' => 'bg-violet-50 text-violet-700 ring-violet-600/20',
        'read_only' => 'bg-slate-100 text-slate-700 ring-slate-500/20', 'paused' => 'bg-slate-100 text-slate-700 ring-slate-500/20',
        'archived' => 'bg-slate-100 text-slate-500 ring-slate-500/20', 'cancelled' => 'bg-slate-100 text-slate-600 ring-slate-500/20',
        'closed' => 'bg-slate-100 text-slate-600 ring-slate-500/20', 'off' => 'bg-slate-100 text-slate-500 ring-slate-500/20',
        'not_required' => 'bg-slate-100 text-slate-500 ring-slate-500/20', 'unknown' => 'bg-slate-100 text-slate-500 ring-slate-500/20',
        'awaiting_customer' => 'bg-sky-50 text-sky-700 ring-sky-600/20', 'dismissed' => 'bg-slate-100 text-slate-600 ring-slate-500/20',
        'suspended' => 'bg-rose-50 text-rose-700 ring-rose-600/20', 'failed' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        'expired' => 'bg-rose-50 text-rose-700 ring-rose-600/20', 'missing' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        'mismatch' => 'bg-rose-50 text-rose-700 ring-rose-600/20', 'blocked' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        'refunded' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20', 'void' => 'bg-slate-100 text-slate-500 ring-slate-500/20',
        'actioned' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', 'invalid' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
    ];
    $cls = $map[$status] ?? 'bg-slate-100 text-slate-600 ring-slate-500/20';
@endphp
<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset $cls"]) }}>
    <span class="size-1.5 rounded-full bg-current opacity-70"></span>{{ $slot->isEmpty() ? \Illuminate\Support\Str::of($status)->replace('_', ' ')->ucfirst() : $slot }}
</span>
