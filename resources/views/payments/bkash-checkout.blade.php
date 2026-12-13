<!DOCTYPE html>
<html lang="en"><head>@include('partials.head')</head>
<body class="flex min-h-screen items-center justify-center bg-slate-50 p-4">
<div class="card w-full max-w-sm">
    <div class="card-header"><h1 class="card-title">Pay with bKash</h1></div>
    <div class="card-body space-y-3 text-sm">
        <div class="flex justify-between"><span class="text-slate-500">Order</span><span class="font-mono">{{ $order->reference }}</span></div>
        <div class="flex justify-between"><span class="text-slate-500">Amount</span><span class="font-semibold">{{ $payment->currency }} {{ $payment->amount }}</span></div>
        <button id="bKash_button" type="button" class="btn w-full bg-pink-600 text-white hover:bg-pink-700">Pay with bKash</button>
        <p id="bkash-status" class="hint" role="status">The bKash window opens automatically. If it does not, press the button.</p>
        <a href="{{ $callbackUrl }}?paymentID={{ urlencode($payment->gateway_payment_id) }}&status=cancel" class="btn-ghost w-full">Cancel and go back</a>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="{{ $scriptUrl }}"></script>
<script>
(function () {
    var payload = @json($payload);
    var callback = @json($callbackUrl);
    var go = function (status) { window.location.href = callback + '?paymentID=' + encodeURIComponent(payload.paymentID) + '&status=' + status; };
    if (typeof bKash === 'undefined') {
        document.getElementById('bkash-status').textContent = 'The bKash payment window could not be loaded. Check your connection and reload this page.';
        return;
    }
    bKash.init({
        paymentMode: 'checkout',
        paymentRequest: { amount: payload.amount, intent: 'sale' },
        createRequest: function () { bKash.create().onSuccess(payload); },
        // Authorised in the popup: our server executes and verifies the payment.
        executeRequestOnAuthorization: function () { go('success'); },
        onClose: function () { go('cancel'); }
    });
    setTimeout(function () { document.getElementById('bKash_button').click(); }, 300);
})();
</script>
</body></html>
