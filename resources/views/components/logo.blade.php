<a href="{{ $attributes->get('href', route('home')) }}" class="flex items-center gap-2 font-semibold text-slate-900 no-underline">
    @if ($brand['logo'])
        <img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}" class="h-8 w-auto">
    @else
        <span class="flex size-8 items-center justify-center rounded-lg bg-brand text-white">
            <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/></svg>
        </span>
        <span class="text-lg tracking-tight">{{ $brand['name'] }}</span>
    @endif
</a>
