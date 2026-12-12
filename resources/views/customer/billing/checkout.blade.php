@extends('layouts.app')
@section('title', 'Checkout')
@section('content')
<x-page-header title="Checkout" eyebrow="Billing" />
<div class="grid max-w-4xl gap-6 lg:grid-cols-5">
    <div class="card lg:col-span-3">
        <div class="card-header"><h2 class="card-title">{{ $plan->name }} plan</h2>
            @unless ($plan->is_free)
            <div class="inline-flex rounded-lg border border-slate-200 p-0.5 text-sm">
                <a href="{{ route('dashboard.billing.checkout', [$plan, 'interval' => 'monthly', 'coupon' => $coupon]) }}" class="rounded-md px-3 py-1 no-underline {{ $interval === 'monthly' ? 'bg-slate-900 text-white' : 'text-slate-600' }}">Monthly</a>
                <a href="{{ route('dashboard.billing.checkout', [$plan, 'interval' => 'yearly', 'coupon' => $coupon]) }}" class="rounded-md px-3 py-1 no-underline {{ $interval === 'yearly' ? 'bg-slate-900 text-white' : 'text-slate-600' }}">Yearly</a>
            </div>
            @endunless
        </div>
        <div class="p-6 text-sm">
            <p class="text-slate-600">{{ $plan->description }}</p>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                @foreach ($plan->features as $f)
                    @php $def = config('plans.features.'.$f->key); @endphp
                    @if ($def)<li class="flex justify-between gap-2 rounded bg-slate-50 px-3 py-2"><span class="text-slate-600">{{ $def['label'] }}</span><span class="font-medium">{{ is_bool($f->value) ? ($f->value ? 'Yes' : 'No') : ($f->value ?? 'Unlimited') }}</span></li>@endif
                @endforeach
            </ul>
            @unless ($plan->is_free)
            <form method="GET" class="mt-6 flex max-w-sm gap-2"><input type="hidden" name="interval" value="{{ $interval }}"><input name="coupon" value="{{ $coupon }}" class="input" placeholder="Coupon code" aria-label="Coupon code"><button class="btn-secondary">Apply</button></form>
            @if ($couponError)<p class="error">{{ $couponError }}</p>@endif
            @endunless
        </div>
    </div>
    <form method="POST" action="{{ route('dashboard.billing.order', $plan) }}" class="card self-start lg:col-span-2">
        @csrf
        <input type="hidden" name="interval" value="{{ $interval }}"><input type="hidden" name="coupon" value="{{ $quote['coupon'] }}">
        <div class="card-header"><h2 class="card-title">Summary</h2></div>
        <dl class="space-y-2 p-6 text-sm">
            <div class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd>{{ $quote['currency'] }} {{ number_format((float) $quote['subtotal'], 2) }}</dd></div>
            @if ((float) $quote['discount'] > 0)<div class="flex justify-between text-emerald-700"><dt>Discount ({{ $quote['coupon'] }})</dt><dd>-{{ number_format((float) $quote['discount'], 2) }}</dd></div>@endif
            @if ((float) $quote['tax'] > 0)<div class="flex justify-between"><dt class="text-slate-500">Tax ({{ $quote['tax_rate'] }}%)</dt><dd>{{ number_format((float) $quote['tax'], 2) }}</dd></div>@endif
            <div class="flex justify-between border-t border-slate-100 pt-3 text-base font-semibold"><dt>Total</dt><dd>{{ $quote['currency'] }} {{ number_format((float) $quote['total'], 2) }}</dd></div>
        </dl>
        <div class="space-y-4 border-t border-slate-100 p-6">
            <label class="flex items-start gap-2 text-sm text-slate-600"><input type="checkbox" name="accept_terms" value="1" class="checkbox mt-0.5" required> I agree to the <a href="{{ route('public.legal', 'terms') }}" target="_blank">Terms</a> and <a href="{{ route('public.legal', 'acceptable-use') }}" target="_blank">Acceptable Use Policy</a>.</label>
            @error('accept_terms')<p class="error">{{ $message }}</p>@enderror
            @if ((float) $quote['total'] > 0)
                @php $bal = app(\App\Services\Wallet\WalletService::class)->balance(auth()->user()); $canWallet = (float) $bal >= (float) $quote['total']; @endphp
                <button name="method" value="wallet" class="btn-secondary w-full" @disabled(! $canWallet)>Pay from balance (BDT {{ number_format((float) $bal, 2) }})</button>
                @unless ($canWallet)<p class="text-center text-xs text-slate-500">Not enough balance. <a href="{{ route('dashboard.wallet') }}">Add credit</a></p>@endunless
                @error('balance')<p class="error">{{ $message }}</p>@enderror
                <button name="method" value="bkash" class="btn-primary w-full">Pay with bKash</button>
            @else
                <button class="btn-primary w-full">Activate plan</button>
            @endif
            @if ((float) $quote['total'] > 0)<p class="text-center text-xs text-slate-500">You'll be redirected to bKash. We never see your PIN. Your plan activates only after bKash confirms the payment.</p>@endif
        </div>
    </form>
</div>
@endsection
