<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

/** Payment adapter contract so more gateways can be added later (spec §11). */
interface PaymentGateway
{
    public function name(): string;

    /** Create a payment and return the hosted checkout redirect URL. */
    public function create(Order $order, Payment $payment, string $callbackUrl): GatewayResult;

    /** Complete an authorized payment (bKash "execute"). */
    public function execute(string $gatewayPaymentId): GatewayResult;

    /** Server-to-server status query. The only source of truth for activation. */
    public function query(string $gatewayPaymentId): GatewayResult;

    public function refund(Payment $payment, string $amount, string $reason): GatewayResult;
}
