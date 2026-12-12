<!DOCTYPE html>
<html lang="en"><head>@include('partials.head')</head>
<body class="flex min-h-screen items-center justify-center bg-pink-50 p-4">
<div class="card w-full max-w-sm">
    <div class="rounded-t-xl bg-pink-600 px-6 py-4 text-white"><p class="text-xs uppercase tracking-wider opacity-80">Local payment simulator</p><p class="text-lg font-semibold">bKash-style checkout (fake driver)</p></div>
    <div class="card-body space-y-3 text-sm">
        <p class="rounded bg-amber-50 px-3 py-2 text-xs text-amber-800">Development only. Set BKASH_DRIVER=bkash with sandbox credentials to use the real bKash flow.</p>
        <div class="flex justify-between"><span class="text-slate-500">Invoice</span><span class="font-mono">{{ $payment['merchantInvoiceNumber'] }}</span></div>
        <div class="flex justify-between"><span class="text-slate-500">Amount</span><span class="font-semibold">{{ $payment['currency'] }} {{ $payment['amount'] }}</span></div>
        <form method="POST" action="{{ route('fake-gateway.decide', $id) }}" class="grid gap-2 pt-2">
            @csrf
            <button name="outcome" value="success" class="btn bg-pink-600 text-white hover:bg-pink-700">Approve payment</button>
            <button name="outcome" value="fail" class="btn-secondary">Simulate failure</button>
            <button name="outcome" value="cancel" class="btn-ghost">Cancel</button>
        </form>
    </div>
</div>
</body></html>
