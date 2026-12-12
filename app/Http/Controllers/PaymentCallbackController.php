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
            return redirect()->route('dashboard.billing')->withErrors(['general' => 'We could not match this payment. If you were charged, contact support.']);
        }
        $order = $payment->order;

        return match ($payment->status) {
            'completed' => redirect()->route('dashboard.billing.order.show', $order)->with('success', 'Payment verified. Your subscription is active.'),
            'pending' => redirect()->route('dashboard.billing.order.show', $order)->with('warning', 'Your payment is being verified. This page will update shortly.'),
            'mismatch' => redirect()->route('dashboard.billing.order.show', $order)->withErrors(['general' => 'We could not verify this payment automatically. Our team has been notified.']),
            'cancelled' => redirect()->route('dashboard.billing.order.show', $order)->with('warning', 'Payment cancelled. You can try again.'),
            default => redirect()->route('dashboard.billing.order.show', $order)->withErrors(['general' => 'Payment failed: '.($payment->failure_reason ?: 'declined').'.']),
        };
    }
}
