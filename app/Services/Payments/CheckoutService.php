<?php

namespace App\Services\Payments;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Invoices\InvoiceService;
use App\Services\Notifications\Notifier;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\Wallet\WalletService;
use App\Support\Money;

/**
 * Checkout flow (spec §11). The browser redirect is never trusted: activation happens only after a
 * server-to-server status query confirms amount, currency, invoice reference and transaction id.
 * Callback processing is idempotent and safe against replays.
 */
class CheckoutService
{
    public function __construct(
        private PaymentGatewayManager $gateways,
        private SubscriptionService $subscriptions,
        private InvoiceService $invoices,
        private AuditLogger $audit,
        private Notifier $notifier,
    ) {}

    /** Server-side price calculation. All amounts are strings with 2 decimals (bcmath). */
    public function quote(User $user, Plan $plan, string $interval, ?string $couponCode = null): array
    {
        if (! $plan->is_active) {
            throw ServiceException::make('plan_unavailable', 'This plan is not available.', 'plan');
        }
        if (! $plan->is_free && ! in_array($interval, ['monthly', 'yearly'], true)) {
            throw ServiceException::make('invalid_interval', 'Choose monthly or yearly billing.', 'interval');
        }
        $interval = $plan->is_free ? 'free' : $interval;
        $subtotal = $this->money($plan->priceFor($interval));

        // Reseller markup applies to customers of a white-label tenant.
        if ($user->tenant && Money::compare((string) $user->tenant->markup_percent, '0') > 0) {
            $subtotal = Money::add($subtotal, Money::percentOf($subtotal, (string) $user->tenant->markup_percent));
        }

        $discount = '0.00';
        $coupon = null;
        if ($couponCode) {
            $coupon = Coupon::whereRaw('lower(code) = ?', [strtolower(trim($couponCode))])->first();
            if (! $coupon || ! $coupon->isRedeemableFor($plan)) {
                throw ServiceException::make('invalid_coupon', 'This coupon is invalid or has expired.', 'coupon');
            }
            $discount = $coupon->type === 'percent'
                ? Money::percentOf($subtotal, (string) $coupon->value)
                : $this->money((string) $coupon->value);
            if (Money::compare($discount, $subtotal) > 0) {
                $discount = $subtotal;
            }
        }

        $taxable = Money::sub($subtotal, $discount);
        $taxRate = (string) Setting::get('tax_percent', '0');
        $tax = Money::percentOf($taxable, $taxRate);
        $total = Money::add($taxable, $tax);

        return [
            'plan_id' => $plan->id, 'plan' => $plan->name, 'interval' => $interval,
            'subtotal' => $subtotal, 'discount' => $discount, 'tax_rate' => $taxRate, 'tax' => $tax, 'total' => $total,
            'currency' => $plan->currency, 'coupon_id' => $coupon?->id, 'coupon' => $coupon?->code,
        ];
    }

    public function createOrder(User $user, Plan $plan, string $interval, ?string $couponCode = null): Order
    {
        $q = $this->quote($user, $plan, $interval, $couponCode);

        $order = Order::create([
            'reference' => 'ORD'.now()->format('ymd').Str::upper(Str::random(8)),
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'plan_id' => $plan->id,
            'coupon_id' => $q['coupon_id'],
            'interval' => $q['interval'],
            'subtotal' => $q['subtotal'],
            'discount' => $q['discount'],
            'tax' => $q['tax'],
            'total' => $q['total'],
            'currency' => $q['currency'],
            'price_snapshot' => $q + ['plan_slug' => $plan->slug, 'price_monthly' => (string) $plan->price_monthly, 'price_yearly' => (string) $plan->price_yearly],
            'status' => 'pending',
            'expires_at' => now()->addMinutes(config('platform.billing.order_ttl_minutes')),
        ]);
        $this->audit->log('order.created', $order, ['total' => $q['total'], 'plan' => $plan->slug], $user);

        // Zero-total orders (free plan, 100% coupon) complete without a gateway.
        if (Money::compare($q['total'], '0') === 0) {
            $this->completeZeroOrder($order);
        }

        return $order->refresh();
    }

    /** @return string redirect URL to the gateway's hosted checkout */
    public function startPayment(Order $order, ?string $gatewayName = null): string
    {
        if ($order->status !== 'pending' || ($order->expires_at && $order->expires_at->isPast())) {
            throw ServiceException::make('order_not_payable', 'This order can no longer be paid. Please start a new checkout.', 'general', 409);
        }
        $gateway = $this->gateways->gateway($gatewayName);

        $payment = Payment::create([
            'order_id' => $order->id, 'user_id' => $order->user_id, 'gateway' => $gateway->name(),
            'amount' => $order->total, 'currency' => $order->currency, 'status' => 'initiated',
        ]);

        try {
            $result = $gateway->create($order, $payment, route('payments.callback', ['gateway' => $gateway->name()]));
        } catch (ProviderException $e) {
            $payment->update(['status' => 'failed', 'failure_reason' => $e->safeMessage]);
            throw ServiceException::make('gateway_error', $e->safeMessage, 'general', 502);
        }

        $payment->update(['gateway_payment_id' => $result->gatewayPaymentId, 'status' => 'pending', 'gateway_response' => $result->raw]);
        $this->audit->log('payment.initiated', $payment, ['order' => $order->reference, 'gateway_payment_id' => $result->gatewayPaymentId], $order->user);

        return $result->redirectUrl;
    }

    /**
     * Handle a gateway callback. Returns the payment (possibly unchanged) for redirect messaging.
     * Duplicate/replayed callbacks are recorded once and never activate twice.
     */
    /** Set by handleCallback when the same callback had already been processed (duplicate). */
    public bool $lastCallbackWasReplay = false;

    public function handleCallback(string $gatewayName, array $params, ?string $ip = null): ?Payment
    {
        $this->lastCallbackWasReplay = false;
        $paymentId = (string) ($params['paymentID'] ?? '');
        $status = (string) ($params['status'] ?? '');
        if ($paymentId === '' || ! in_array($status, ['success', 'failure', 'cancel'], true)) {
            return null;
        }

        $payment = Payment::where('gateway', $gatewayName)->where('gateway_payment_id', $paymentId)->first();

        try {
            // Savepoint so a duplicate key never poisons an enclosing transaction (PostgreSQL aborts it otherwise).
            $event = DB::transaction(fn () => PaymentEvent::create([
                'payment_id' => $payment?->id, 'gateway' => $gatewayName,
                'event_key' => $gatewayName.':'.$paymentId.':'.$status,
                'type' => 'callback.'.$status, 'payload' => array_intersect_key($params, array_flip(['paymentID', 'status', 'signature'])),
                'ip_address' => $ip,
            ]));
        } catch (UniqueConstraintViolationException) {
            // Replay: already handled; report current state without re-processing.
            $this->lastCallbackWasReplay = true;

            return $payment?->refresh();
        }

        if (! $payment) {
            $event->update(['status' => 'ignored', 'error' => 'Unknown payment', 'processed_at' => now()]);

            return null;
        }

        try {
            $payment = $this->process($payment, $status);
            $event->update(['status' => 'processed', 'processed_at' => now()]);
        } catch (\Throwable $e) {
            $event->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 250), 'processed_at' => now()]);
            throw $e;
        }

        return $payment;
    }

    /** Admin reconciliation: re-query the gateway and apply the verified state. */
    public function reconcile(Payment $payment, ?User $actor = null): Payment
    {
        $this->audit->log('payment.reconcile_requested', $payment, [], $actor);

        return $this->process($payment, 'query');
    }

    /**
     * Pays a pending plan order from the wallet balance: balance check, debit, payment record,
     * activation and invoice happen in one transaction, so a failure leaves nothing half-done.
     */
    public function payWithWallet(Order $order): Payment
    {
        return DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();
            if ($order->kind === 'wallet_topup') {
                throw ServiceException::make('order_not_payable', 'Account credit cannot be paid with account credit.', 'general', 409);
            }
            if ($order->status !== 'pending' || ($order->expires_at && $order->expires_at->isPast())) {
                throw ServiceException::make('order_not_payable', 'This order can no longer be paid. Please start a new checkout.', 'general', 409);
            }
            $user = $order->user;
            $payment = Payment::create([
                'order_id' => $order->id, 'user_id' => $user->id, 'gateway' => 'wallet', 'amount' => $order->total,
                'currency' => $order->currency, 'status' => 'initiated',
            ]);
            $plan = $order->plan;
            $tx = app(WalletService::class)->debit($user, (string) $order->total, ($plan?->name ?? 'Plan').' plan ('.ucfirst((string) $order->interval).') — order '.$order->reference, 'plan', $order, 'order:'.$order->id, ['order_id' => $order->id, 'payment_id' => $payment->id]);
            $payment->update(['status' => 'completed', 'transaction_id' => 'WAL-'.$tx->public_id, 'gateway_payment_id' => 'WAL-'.$tx->public_id, 'verified_at' => now()]);
            $order->update(['status' => 'paid', 'paid_at' => now()]);
            if ($order->coupon_id) {
                Coupon::whereKey($order->coupon_id)->increment('redemptions');
            }
            $order->setRelation('user', $user);
            $this->subscriptions->applyPaidOrder($order);
            $invoice = $this->invoices->issueForOrder($order, $payment);
            $this->audit->log('payment.completed', $payment, ['order' => $order->reference, 'gateway' => 'wallet'], $user);
            $this->notifier->send($user, 'payment_success', ['amount' => (string) $payment->amount, 'currency' => $payment->currency, 'trx' => $payment->transaction_id]);
            $this->notifier->send($user, 'invoice_generated', ['number' => $invoice->number, 'amount' => (string) $invoice->total, 'currency' => $invoice->currency]);

            return $payment;
        });
    }

    public function refund(Payment $payment, string $amount, string $reason, User $actor): Payment
    {
        if ($payment->status !== 'completed') {
            throw ServiceException::make('not_refundable', 'Only completed payments can be refunded.', 'general', 409);
        }
        $remaining = Money::sub((string) $payment->amount, (string) $payment->refunded_amount);
        $amount = Money::normalize($amount);
        if (Money::compare($amount, '0') <= 0 || Money::compare($amount, $remaining) > 0) {
            throw ServiceException::make('invalid_amount', "Refund must be between 0.01 and {$remaining}.", 'amount');
        }
        if ($payment->gateway === 'wallet') {
            // Wallet payments are refunded back to the wallet balance.
            $tx = app(WalletService::class)->credit($payment->user, $amount, 'Refund for order '.$payment->order->reference.': '.$reason, 'refund', $payment->order, null, ['order_id' => $payment->order_id, 'payment_id' => $payment->id]);
            $result = new GatewayResult('completed', $payment->gateway_payment_id, 'WAL-'.$tx->public_id, $amount, $payment->currency);
        } else {
            try {
                $result = $this->gateways->gateway($payment->gateway)->refund($payment, $amount, $reason);
            } catch (ProviderException $e) {
                throw ServiceException::make('gateway_error', $e->safeMessage, 'general', 502);
            }
        }
        if ($result->status !== 'completed') {
            throw ServiceException::make('refund_failed', $result->message ?: 'The gateway declined the refund.', 'general', 502);
        }
        $refunded = Money::add((string) $payment->refunded_amount, $amount);
        $full = Money::compare($refunded, (string) $payment->amount) === 0;
        $payment->update(['refunded_amount' => $refunded, 'status' => $full ? 'refunded' : 'completed']);
        if ($full) {
            $payment->order->update(['status' => 'refunded']);
        }
        PaymentEvent::create([
            'payment_id' => $payment->id, 'gateway' => $payment->gateway, 'event_key' => $payment->gateway.':refund:'.($result->transactionId ?? Str::uuid()),
            'type' => 'refund', 'payload' => ['amount' => $amount, 'reason' => $reason], 'status' => 'processed', 'processed_at' => now(),
        ]);
        $this->invoices->issueCreditNote($payment->order->invoice, $amount, $reason);
        $this->audit->log('payment.refunded', $payment, ['amount' => $amount, 'reason' => $reason], $actor);

        return $payment;
    }

    /** Scheduled: expire stale pending orders and reconcile pending payments. */
    public function sweep(): array
    {
        $reconciled = 0;
        Payment::where('status', 'pending')->where('created_at', '<=', now()->subMinutes(10))->where('created_at', '>=', now()->subDays(2))
            ->each(function (Payment $p) use (&$reconciled) {
                try {
                    $this->process($p, 'query');
                    $reconciled++;
                } catch (\Throwable) {
                    // left for the next sweep / manual reconciliation
                }
            });
        $expired = Order::where('status', 'pending')->where('expires_at', '<=', now()->subHours(2))
            ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['pending', 'completed', 'mismatch']))
            ->update(['status' => 'expired']);

        return ['reconciled' => $reconciled, 'orders_expired' => $expired];
    }

    private function process(Payment $payment, string $callbackStatus): Payment
    {
        return DB::transaction(function () use ($payment, $callbackStatus) {
            /** @var Payment $payment */
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();

            if (in_array($payment->status, ['completed', 'refunded'], true)) {
                return $payment; // idempotent: never activate twice
            }

            $gateway = $this->gateways->gateway($payment->gateway);

            if ($callbackStatus === 'cancel' || $callbackStatus === 'failure') {
                // Confirm with the gateway rather than trusting the browser either way.
                $result = $gateway->query($payment->gateway_payment_id);
                if ($result->status !== 'completed') {
                    $payment->update(['status' => $callbackStatus === 'cancel' ? 'cancelled' : 'failed', 'failure_reason' => $result->message ?: ucfirst($callbackStatus), 'gateway_response' => $result->raw]);
                    $this->audit->log('payment.'.$payment->status, $payment, ['order' => $order->reference]);
                    $this->notifier->send($payment->user, 'payment_failed', ['reference' => $order->reference, 'reason' => $payment->failure_reason]);

                    return $payment;
                }
            } else {
                try {
                    $result = $callbackStatus === 'success' ? $gateway->execute($payment->gateway_payment_id) : $gateway->query($payment->gateway_payment_id);
                    if ($result->status !== 'completed' && $callbackStatus === 'success') {
                        $result = $gateway->query($payment->gateway_payment_id);
                    }
                } catch (ProviderException $e) {
                    $payment->update(['failure_reason' => $e->safeMessage]);
                    $this->audit->log('payment.verify_error', $payment, ['reason' => $e->safeMessage]);

                    return $payment; // stays pending; reconciliation will retry
                }
            }

            if ($result->status === 'pending') {
                return $payment;
            }
            if ($result->status !== 'completed') {
                $payment->update(['status' => $result->status === 'cancelled' ? 'cancelled' : 'failed', 'failure_reason' => $result->message, 'gateway_response' => $result->raw]);

                return $payment;
            }

            // Verify everything that matters before activation.
            $problems = [];
            if ($result->amount === null || Money::compare($result->amount, (string) $order->total) !== 0) {
                $problems[] = 'amount';
            }
            if (strtoupper((string) $result->currency) !== strtoupper($order->currency)) {
                $problems[] = 'currency';
            }
            if ($result->merchantReference !== null && $result->merchantReference !== $order->reference) {
                $problems[] = 'reference';
            }
            if (! $result->transactionId) {
                $problems[] = 'transaction_id';
            } elseif (Payment::where('transaction_id', $result->transactionId)->where('id', '!=', $payment->id)->exists()) {
                $problems[] = 'duplicate_transaction';
            }

            if ($problems) {
                $payment->update(['status' => 'mismatch', 'failure_reason' => 'Verification failed: '.implode(', ', $problems), 'gateway_response' => $result->raw]);
                $this->audit->log('payment.mismatch', $payment, ['problems' => $problems, 'order' => $order->reference]);

                return $payment;
            }

            $payment->update([
                'status' => 'completed', 'transaction_id' => $result->transactionId, 'verified_at' => now(),
                'gateway_response' => $result->raw, 'failure_reason' => null,
            ]);
            if ($order->status !== 'paid') {
                $order->update(['status' => 'paid', 'paid_at' => now()]);
                if ($order->coupon_id) {
                    Coupon::whereKey($order->coupon_id)->increment('redemptions');
                }
                $order->setRelation('user', $payment->user);
                if ($order->kind === 'wallet_topup') {
                    app(WalletService::class)->credit($payment->user, (string) $order->total, 'Account credit via '.ucfirst($payment->gateway).' (TrxID '.$result->transactionId.')', 'topup', $order, 'topup:'.$order->id, ['order_id' => $order->id, 'payment_id' => $payment->id]);
                } else {
                    $this->subscriptions->applyPaidOrder($order);
                }
                $invoice = $this->invoices->issueForOrder($order, $payment);
                $this->notifier->send($payment->user, 'payment_success', ['amount' => (string) $payment->amount, 'currency' => $payment->currency, 'trx' => $payment->transaction_id]);
                $this->notifier->send($payment->user, 'invoice_generated', ['number' => $invoice->number, 'amount' => (string) $invoice->total, 'currency' => $invoice->currency]);
            }
            $this->audit->log('payment.completed', $payment, ['order' => $order->reference, 'trx' => $result->transactionId]);

            return $payment;
        });
    }

    private function completeZeroOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order->update(['status' => 'paid', 'paid_at' => now()]);
            if ($order->coupon_id) {
                Coupon::whereKey($order->coupon_id)->increment('redemptions');
            }
            $this->subscriptions->applyPaidOrder($order);
            if (! $order->plan->is_free) {
                $this->invoices->issueForOrder($order, null);
            }
        });
    }

    private function money(string $v): string
    {
        return Money::normalize($v);
    }
}
