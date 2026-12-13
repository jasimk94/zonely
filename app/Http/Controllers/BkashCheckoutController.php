<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Payments\BkashGateway;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * bKash Checkout (popup) product: shows the bKash checkout.js window for a payment created
 * server-side. When bKash authorises it, the page goes to our callback, which executes and
 * verifies the payment server-to-server (nothing is trusted from the browser).
 */
class BkashCheckoutController extends Controller
{
    public function show(Request $request, string $paymentId, PaymentGatewayManager $gateways): View|RedirectResponse
    {
        $payment = Payment::where('gateway', 'bkash')->where('gateway_payment_id', $paymentId)->with('order')->firstOrFail();
        abort_unless($payment->user_id === $request->user()->id, 404);

        if ($payment->status !== 'pending') {
            return redirect()->route('dashboard.billing.order.show', $payment->order);
        }
        $gateway = $gateways->gateway('bkash');
        abort_unless($gateway instanceof BkashGateway && $gateway->product() === 'checkout', 404);

        return view('payments.bkash-checkout', [
            'payment' => $payment,
            'order' => $payment->order,
            'scriptUrl' => $gateway->scriptUrl(),
            'payload' => $gateway->checkoutPayload($payment),
            'callbackUrl' => route('payments.callback', ['gateway' => 'bkash']),
        ]);
    }
}
