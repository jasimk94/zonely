{{-- Bulk pause/resume bar. Checkboxes elsewhere on the page use form="{{ $formId }}". --}}
<form id="{{ $formId }}" method="POST" data-confirm="Apply this bulk action to the selected items? Nothing is deleted." action="{{ $action }}" class="flex flex-col gap-2 border-b border-slate-100 bg-slate-50 p-3 sm:flex-row sm:items-center"
      x-data="{ count: 0, act: '' }" x-init="$root.closest('.card').addEventListener('change', () => count = $root.closest('.card').querySelectorAll('input[form={{ $formId }}][name=\'ids[]\']:checked').length)">
    @csrf
    <span class="text-sm text-slate-600"><span x-text="count">0</span> selected</span>
    <select name="action" x-model="act" class="input sm:w-44" aria-label="Bulk action" required>
        <option value="">Bulk action…</option>
        @foreach ($actions as $v => $label)<option value="{{ $v }}">{{ $label }}</option>@endforeach
    </select>
    <input name="reason" class="input sm:flex-1" placeholder="Reason (shown to the customer)" aria-label="Reason" x-show="act === 'suspend'" x-cloak maxlength="255">
    <button class="btn-secondary" :disabled="!count || !act">Apply</button>
</form>
