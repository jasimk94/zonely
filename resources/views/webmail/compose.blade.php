@extends('layouts.webmail')
@section('title', $prefill['draft'] ? 'Edit draft' : 'New message')
@php
    $fmtSize = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1).' MB' : max(1, (int) round($b / 1024)).' KB';
    $initialHtml = old('html', $prefill['html']);
    if ($initialHtml === '' && $box->signature && ! $prefill['draft']) {
        $initialHtml = '<p><br></p><p><br></p><div class="signature">-- <br>'.nl2br(e($box->signature)).'</div>';
    }
@endphp
@section('content')
<form method="POST" action="{{ route('webmail.send') }}" enctype="multipart/form-data" class="flex min-h-[calc(100vh-6rem)] flex-col"
      x-data="composer(@js(['showCc' => (bool) (old('cc', $prefill['cc']) || old('bcc', $prefill['bcc'])), 'draft' => $prefill['draft']?->public_id, 'saveUrl' => route('webmail.send')]))"
      @submit="sync()">
    @csrf
    <input type="hidden" name="html" x-ref="html">
    <input type="hidden" name="draft" x-ref="draft" :value="draft">
    @if ($prefill['in_reply_to'])<input type="hidden" name="in_reply_to" value="{{ $prefill['in_reply_to'] }}">@endif
    @if ($prefill['forward_of'])<input type="hidden" name="forward_of" value="{{ $prefill['forward_of'] }}">@endif

    <div class="flex items-center justify-between rounded-t-2xl border-b border-slate-100 px-4 py-3">
        <h1 class="text-base font-semibold text-slate-900">{{ $prefill['draft'] ? 'Edit draft' : ($prefill['in_reply_to'] ? 'Reply' : ($prefill['forward_of'] ? 'Forward' : 'New message')) }}</h1>
        <span class="text-xs text-slate-500" x-text="status"></span>
    </div>

    <div class="divide-y divide-slate-100 px-4 text-sm">
        <div class="flex items-center gap-2 py-1">
            <label for="to" class="w-14 shrink-0 text-slate-500">To</label>
            <input id="to" name="to" value="{{ old('to', $prefill['to']) }}" autocomplete="off" placeholder="name@example.com, another@example.com"
                   class="min-w-0 flex-1 border-0 px-0 py-2 text-sm focus:ring-0" @input.debounce.1500ms="autosave()">
            <button type="button" x-show="!showCc" @click="showCc = true" class="shrink-0 text-xs text-slate-500 hover:text-slate-800">Cc / Bcc</button>
        </div>
        <div class="flex items-center gap-2 py-1" x-show="showCc" x-cloak>
            <label for="cc" class="w-14 shrink-0 text-slate-500">Cc</label>
            <input id="cc" name="cc" value="{{ old('cc', $prefill['cc']) }}" autocomplete="off" class="min-w-0 flex-1 border-0 px-0 py-2 text-sm focus:ring-0">
        </div>
        <div class="flex items-center gap-2 py-1" x-show="showCc" x-cloak>
            <label for="bcc" class="w-14 shrink-0 text-slate-500">Bcc</label>
            <input id="bcc" name="bcc" value="{{ old('bcc', $prefill['bcc']) }}" autocomplete="off" class="min-w-0 flex-1 border-0 px-0 py-2 text-sm focus:ring-0">
        </div>
        <div class="flex items-center gap-2 py-1">
            <label for="subject" class="w-14 shrink-0 text-slate-500">Subject</label>
            <input id="subject" name="subject" value="{{ old('subject', $prefill['subject']) }}" maxlength="250" class="min-w-0 flex-1 border-0 px-0 py-2 text-sm focus:ring-0" @input.debounce.1500ms="autosave()">
        </div>
    </div>

    {{-- Formatting toolbar --}}
    <div class="flex flex-wrap items-center gap-0.5 border-y border-slate-100 bg-slate-50/60 px-3 py-1.5" role="toolbar" aria-label="Formatting">
        @php $tb = 'grid size-8 place-items-center rounded text-slate-600 hover:bg-white hover:shadow-sm'; @endphp
        <button type="button" class="{{ $tb }} font-bold" @click="cmd('bold')" title="Bold (Ctrl+B)">B</button>
        <button type="button" class="{{ $tb }} italic" @click="cmd('italic')" title="Italic (Ctrl+I)">I</button>
        <button type="button" class="{{ $tb }} underline" @click="cmd('underline')" title="Underline (Ctrl+U)">U</button>
        <button type="button" class="{{ $tb }} line-through" @click="cmd('strikeThrough')" title="Strikethrough">S</button>
        <span class="mx-1 h-5 w-px bg-slate-200"></span>
        <button type="button" class="{{ $tb }}" @click="cmd('insertUnorderedList')" title="Bulleted list"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1" fill="currentColor"/><circle cx="4.5" cy="12" r="1" fill="currentColor"/><circle cx="4.5" cy="18" r="1" fill="currentColor"/></svg></button>
        <button type="button" class="{{ $tb }}" @click="cmd('insertOrderedList')" title="Numbered list"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10 6h10M10 12h10M10 18h10M4 4v4M3 18h3l-3 3h3"/></svg></button>
        <button type="button" class="{{ $tb }}" @click="cmd('formatBlock', 'blockquote')" title="Quote"><svg class="size-4" fill="currentColor" viewBox="0 0 24 24"><path d="M6 17h3l2-4V7H5v6h3zm8 0h3l2-4V7h-6v6h3z"/></svg></button>
        <button type="button" class="{{ $tb }}" @click="link()" title="Insert link"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10 14a5 5 0 007 0l3-3a5 5 0 00-7-7l-1 1M14 10a5 5 0 00-7 0l-3 3a5 5 0 007 7l1-1"/></svg></button>
        <button type="button" class="{{ $tb }}" @click="cmd('removeFormat')" title="Clear formatting"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 4h12M12 4l-4 16M4 20l16-16"/></svg></button>
    </div>

    {{-- Editor --}}
    <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Message body"
         class="prose-sm min-h-72 flex-1 px-4 py-4 text-sm leading-relaxed text-slate-800 outline-none [&_blockquote]:border-l-2 [&_blockquote]:border-slate-300 [&_blockquote]:pl-3 [&_blockquote]:text-slate-600 [&_a]:text-sky-700 [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:pl-6"
         @input.debounce.2000ms="autosave()">{!! \App\Support\HtmlSanitizer::clean($initialHtml) !!}</div>

    {{-- Attachments --}}
    <div class="px-4 pb-2">
        @if ($prefill['attachments']->isNotEmpty())
            <p class="mb-1 text-xs text-slate-500">{{ $prefill['forward_of'] ? 'Forwarded attachments' : 'Attached' }}:</p>
            <div class="mb-2 flex flex-wrap gap-2">
                @foreach ($prefill['attachments'] as $a)
                    <span class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs"><span class="max-w-48 truncate">{{ $a->filename }}</span><span class="text-slate-400">{{ $fmtSize((int) $a->size_bytes) }}</span></span>
                @endforeach
            </div>
        @endif
        <template x-if="files.length">
            <div class="mb-2 flex flex-wrap gap-2">
                <template x-for="f in files" :key="f.name + f.size">
                    <span class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs"><span class="max-w-48 truncate" x-text="f.name"></span><span class="text-slate-400" x-text="size(f.size)"></span></span>
                </template>
            </div>
        </template>
        <p x-show="tooBig" x-cloak class="text-xs text-rose-600">Each attachment can be up to 20 MB, and up to 10 files per message.</p>
    </div>

    <div class="sticky bottom-0 flex flex-wrap items-center gap-2 rounded-b-2xl border-t border-slate-100 bg-white px-4 py-3">
        <button class="inline-flex items-center gap-2 rounded-full px-6 py-2.5 text-sm font-semibold text-white hover:opacity-95" style="background: var(--brand)">
            Send <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 12l16-8-6 16-2-7z"/></svg>
        </button>
        <label class="grid size-10 cursor-pointer place-items-center rounded-full text-slate-600 hover:bg-slate-100" title="Attach files">
            <input type="file" name="attachments[]" multiple class="sr-only" x-ref="files" @change="pick($event)">
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 11l-8.5 8.5a5 5 0 01-7-7L14 4a3.5 3.5 0 015 5l-8.5 8.5a2 2 0 01-3-3L15 7"/></svg>
            <span class="sr-only">Attach files</span>
        </label>
        <button name="intent" value="draft" class="rounded-full px-4 py-2 text-sm text-slate-600 hover:bg-slate-100">Save draft</button>
        <a href="{{ route('webmail.folder', $prefill['draft'] ? 'drafts' : 'inbox') }}" class="ml-auto rounded-full px-4 py-2 text-sm text-slate-500 hover:bg-slate-100">Discard</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
function composer(opts) {
    return {
        showCc: opts.showCc, draft: opts.draft || '', status: '', files: [], tooBig: false, saving: false,
        cmd(c, v = null) { document.execCommand(c, false, v); this.$refs.editor.focus(); },
        link() { const u = prompt('Link address (https://…)'); if (u && /^(https?:|mailto:)/i.test(u)) this.cmd('createLink', u); },
        sync() { this.$refs.html.value = this.$refs.editor.innerHTML; },
        size(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
        pick(e) { this.files = [...e.target.files]; this.tooBig = this.files.length > 10 || this.files.some(f => f.size > 20 * 1048576); },
        // Autosave text as a draft (attachments are saved when the draft is saved or sent).
        autosave() {
            if (this.saving || this.files.length) return;
            const form = this.$root; this.sync();
            const fd = new FormData();
            ['_token', 'to', 'cc', 'bcc', 'subject', 'html', 'in_reply_to', 'forward_of'].forEach(n => { const el = form.querySelector('[name="' + n + '"]'); if (el && el.value) fd.append(n, el.value); });
            if (!fd.get('to') && !fd.get('subject') && this.$refs.editor.innerText.trim() === '') return;
            if (this.draft) fd.append('draft', this.draft);
            fd.append('intent', 'draft');
            this.saving = true; this.status = 'Saving…';
            fetch(opts.saveUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(d => { this.draft = d.draft; this.status = 'Draft saved at ' + d.saved_at; })
                .catch(() => { this.status = 'Could not save draft'; })
                .finally(() => { this.saving = false; });
        },
    };
}
</script>
@endpush
