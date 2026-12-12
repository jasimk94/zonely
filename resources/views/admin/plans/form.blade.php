@extends('layouts.admin')
@section('title', $plan->exists ? 'Edit plan' : 'New plan')
@section('content')
<x-page-header :title="$plan->exists ? 'Edit '.$plan->name : 'New plan'" eyebrow="Billing" />
<form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}" class="card max-w-4xl">
    @csrf @if ($plan->exists) @method('PUT') @endif
    <div class="card-body space-y-6">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-field name="name" label="Name" :value="$plan->name" required />
            <x-field name="slug" label="Slug" :value="$plan->slug" required />
            <x-field name="sort_order" label="Sort order" type="number" :value="$plan->sort_order ?? 0" required />
            <x-field name="price_monthly" label="Monthly price" type="number" step="0.01" :value="$plan->price_monthly ?? 0" required />
            <x-field name="price_yearly" label="Yearly price" type="number" step="0.01" :value="$plan->price_yearly ?? 0" required />
            <x-field name="currency" label="Currency" :value="$plan->currency" maxlength="3" required />
            <x-field name="trial_days" label="Trial days" type="number" :value="$plan->trial_days ?? 0" required />
            <div class="sm:col-span-2"><label class="label" for="description">Description</label><input id="description" name="description" class="input" value="{{ old('description', $plan->description) }}"></div>
        </div>
        <div class="flex flex-wrap gap-6 text-sm">
            @foreach (['is_free' => 'Free plan', 'is_default' => 'Default for new users', 'is_active' => 'Active', 'is_public' => 'Shown on pricing'] as $f => $l)
                <label class="flex items-center gap-2"><input type="hidden" name="{{ $f }}" value="0"><input type="checkbox" name="{{ $f }}" value="1" class="checkbox" @checked(old($f, $plan->$f))> {{ $l }}</label>
            @endforeach
        </div>
        <div>
            <h3 class="mb-1 text-sm font-semibold">Entitlements</h3>
            <p class="mb-3 text-xs text-slate-500">For numeric limits, leave empty for unlimited; 0 means not included.</p>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (config('plans.features') as $key => $def)
                    @php $name = 'features['.str_replace('.', '_', $key).']'; $val = $plan->exists ? $plan->feature($key) : $def['default']; @endphp
                    @if ($def['type'] === 'bool')
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" name="{{ $name }}" value="1" class="checkbox" @checked($val)> {{ $def['label'] }}</label>
                    @elseif ($def['type'] === 'string')
                        <div><label class="label">{{ $def['label'] }}</label><select name="{{ $name }}" class="input">@foreach (['community', 'email', 'priority'] as $o)<option @selected($val === $o)>{{ $o }}</option>@endforeach</select></div>
                    @else
                        <div><label class="label">{{ $def['label'] }}</label><input type="number" min="0" name="{{ $name }}" value="{{ $val }}" class="input" placeholder="{{ $def['type'] === 'limit' ? 'unlimited' : '' }}"></div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4"><a href="{{ route('admin.plans') }}" class="btn-ghost">Cancel</a><button class="btn-primary">Save plan</button></div>
</form>
@endsection
