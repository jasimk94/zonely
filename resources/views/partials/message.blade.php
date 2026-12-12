<div class="card">
    <div class="card-header">
        <div class="min-w-0">
            <h1 class="text-lg font-semibold text-slate-900">{{ $message->subject ?: '(no subject)' }}</h1>
            <p class="mt-1 text-sm text-slate-600">From <span class="font-medium">{{ $message->from_name ? $message->from_name.' <'.$message->from_address.'>' : $message->from_address }}</span></p>
            <p class="text-xs text-slate-500">{{ $message->received_at->toDayDateTimeString() }} · to {{ $message->to_address }}</p>
        </div>
        <a href="{{ $back }}" class="btn-secondary btn-sm">← Inbox</a>
    </div>
    @if ($message->has_attachments)<p class="border-b border-slate-100 bg-amber-50 px-5 py-2 text-xs text-amber-800">This message had attachments. Attachments are not stored for temporary inboxes.</p>@endif
    <iframe src="{{ $bodyUrl }}" sandbox="" referrerpolicy="no-referrer" class="h-[60vh] w-full rounded-b-xl bg-white" title="Message body"></iframe>
</div>
