<form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:flex-wrap">
    @if ($search ?? false)<input name="q" value="{{ request('q') }}" class="input sm:w-64" placeholder="{{ $search }}" aria-label="Search">@endif
    <select name="status" class="input sm:w-44" aria-label="Status"><option value="">Any status</option>@foreach ($statuses as $s)<option @selected(request('status') === $s)>{{ $s }}</option>@endforeach</select>
    {{ $slot ?? '' }}
    <button class="btn-secondary">Filter</button>
</form>
