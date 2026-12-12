<?php

namespace App\Services\Payments;

final class GatewayResult
{
    public function __construct(
        public readonly string $status, // completed, pending, failed, cancelled
        public readonly ?string $gatewayPaymentId = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $amount = null,
        public readonly ?string $currency = null,
        public readonly ?string $merchantReference = null,
        public readonly ?string $redirectUrl = null,
        public readonly array $raw = [],
        public readonly ?string $message = null,
    ) {}
}
