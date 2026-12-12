<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Local simulator with bKash-like semantics for development and tests. The "hosted checkout"
 * page lets a developer approve, fail or cancel; status is only trusted via query().
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'bkash';
    }

    public function create(Order $order, Payment $payment, string $callbackUrl): GatewayResult
    {
        $id = 'FAKE'.Str::upper(Str::random(16));
        Cache::put('fake-pay:'.$id, [
            'status' => 'Initiated', 'amount' => number_format((float) $order->total, 2, '.', ''), 'currency' => $order->currency,
            'merchantInvoiceNumber' => $order->reference, 'callback' => $callbackUrl,
        ], now()->addDay());

        return new GatewayResult('pending', $id, null, null, null, $order->reference, route('fake-gateway.show', $id));
    }

    public static function authorize(string $id, string $outcome): ?string
    {
        $p = Cache::get('fake-pay:'.$id);
        if (! $p) {
            return null;
        }
        $p['status'] = match ($outcome) {
            'success' => 'Authorized', 'cancel' => 'Cancelled', default => 'Failed',
        };
        Cache::put('fake-pay:'.$id, $p, now()->addDay());

        return $p['callback'].(str_contains($p['callback'], '?') ? '&' : '?').http_build_query(['paymentID' => $id, 'status' => $outcome === 'fail' ? 'failure' : $outcome]);
    }

    /** Test helper: tamper with what the gateway will report. */
    public static function override(string $id, array $fields): void
    {
        Cache::put('fake-pay:'.$id, array_merge(Cache::get('fake-pay:'.$id, []), $fields), now()->addDay());
    }

    public function execute(string $gatewayPaymentId): GatewayResult
    {
        $p = Cache::get('fake-pay:'.$gatewayPaymentId);
        if ($p && $p['status'] === 'Authorized') {
            $p['status'] = 'Completed';
            $p['trxID'] ??= 'TRX'.Str::upper(Str::random(10));
            Cache::put('fake-pay:'.$gatewayPaymentId, $p, now()->addDay());
        }

        return $this->query($gatewayPaymentId);
    }

    public function query(string $gatewayPaymentId): GatewayResult
    {
        $p = Cache::get('fake-pay:'.$gatewayPaymentId);
        if (! $p) {
            return new GatewayResult('failed', $gatewayPaymentId, message: 'Payment not found');
        }
        $status = match ($p['status']) {
            'Completed' => 'completed', 'Cancelled' => 'cancelled', 'Failed' => 'failed', default => 'pending',
        };

        return new GatewayResult($status, $gatewayPaymentId, $p['trxID'] ?? null, $p['amount'], $p['currency'], $p['merchantInvoiceNumber'], null, $p);
    }

    public function refund(Payment $payment, string $amount, string $reason): GatewayResult
    {
        return new GatewayResult('completed', $payment->gateway_payment_id, 'RFD'.Str::upper(Str::random(8)), $amount, $payment->currency);
    }
}
