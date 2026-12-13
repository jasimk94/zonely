<?php

namespace App\Http\Controllers;

use App\Services\Payments\CheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** bKash redirects the browser here; the status is verified server-to-server before anything changes. */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, string $gateway, CheckoutService $checkout): RedirectResponse
    {
        abort_unless(array_key_exists($gateway, config('payments.gateways')), 404);
        $payment = $checkout->handleCallback($gateway, $request->only(['paymentID', 'status', 'signature']), $request->ip());

        if (! $payment) {
            return redirect()->route('dashboard.billing.payment-result.unknown');
        }

        // One result page per outcome: success, pending, cancelled, failed, review, duplicate.
        return redirect()->route('dashboard.billing.payment-result', array_filter([
            'order' => $payment->order,
            'payment' => $payment->id,
            'duplicate' => $checkout->lastCallbackWasReplay ? 1 : null,
        ]));
    }
}
