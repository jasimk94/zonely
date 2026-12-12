@props(['label', 'value', 'hint' => null, 'href' => null])
<div class="card card-body">
    <p class="text-sm text-slate-500">{{ $label }}</p>
    <p class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ $value }}</p>
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
    @if ($href)<a href="{{ $href }}" class="mt-3 inline-block text-xs font-medium">View →</a>@endif
</div>
