@props(['label', 'used', 'limit'])
@php $pct = $limit === null ? 0 : ($limit > 0 ? min(100, round($used / $limit * 100)) : 100); @endphp
<div>
    <div class="flex justify-between text-sm"><span class="text-slate-600">{{ $label }}</span><span class="font-medium text-slate-900">{{ $used }} / {{ $limit === null ? '∞' : $limit }}</span></div>
    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $pct >= 90 ? 'bg-rose-500' : 'bg-brand' }}" style="width: {{ $limit === null ? 4 : $pct }}%"></div></div>
</div>
