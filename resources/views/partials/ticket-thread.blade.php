<div class="space-y-4">
    @foreach ($ticket->messages as $m)
        <div class="flex {{ $m->is_staff ? '' : 'justify-end' }}">
            <div class="max-w-[85%] rounded-xl px-4 py-3 text-sm {{ $m->is_staff ? 'bg-white ring-1 ring-slate-200' : 'bg-brand/10' }}">
                <p class="mb-1 text-xs font-medium text-slate-500">{{ $m->is_staff ? 'Support' : ($m->user?->name ?? 'Customer') }} · {{ $m->created_at->diffForHumans() }}</p>
                <div class="whitespace-pre-line break-words text-slate-800">{{ $m->body }}</div>
            </div>
        </div>
    @endforeach
</div>
