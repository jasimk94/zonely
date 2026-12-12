@props(['on', 'label'])
<span class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium {{ $on ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400 line-through' }}">
    <span class="size-1.5 rounded-full {{ $on ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>{{ $label }}
</span>
