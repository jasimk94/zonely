<?php

namespace App\Services\Payments;

use InvalidArgumentException;

class PaymentGatewayManager
{
    public function gateway(?string $name = null): PaymentGateway
    {
        $name ??= config('payments.default');
        $config = config("payments.gateways.{$name}");
        if (! $config) {
            throw new InvalidArgumentException("Unknown payment gateway [{$name}]");
        }

        return match ($config['driver']) {
            'bkash' => new BkashGateway($config),
            'fake' => new FakeGateway,
            default => throw new InvalidArgumentException('Unknown payment driver'),
        };
    }
}
