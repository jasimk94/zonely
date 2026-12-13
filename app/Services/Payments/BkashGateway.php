<?php

namespace App\Services\Payments;

use App\Exceptions\ProviderException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * bKash Tokenized Checkout adapter. Base URL, credentials and endpoint paths come from config
 * (config/payments.php); confirm them against the current bKash merchant documentation.
 */
class BkashGateway implements PaymentGateway
{
    public function __construct(private array $config) {}

    public function name(): string
    {
        return 'bkash';
    }

    public function create(Order $order, Payment $payment, string $callbackUrl): GatewayResult
    {
        $res = $this->post('create', [
            'mode' => '0011',
            'payerReference' => substr($order->user->public_id, 0, 20),
            'callbackURL' => $callbackUrl,
            'amount' => number_format((float) $order->total, 2, '.', ''),
            'currency' => $order->currency,
            'intent' => 'sale',
            'merchantInvoiceNumber' => $order->reference,
        ]);
        if (empty($res['paymentID']) || empty($res['bkashURL'])) {
            throw new ProviderException('bkash', 'bKash could not start the payment. Please try again.', true, null, null, json_encode($this->safe($res)));
        }

        return new GatewayResult('pending', $res['paymentID'], null, $res['amount'] ?? null, $res['currency'] ?? null, $res['merchantInvoiceNumber'] ?? null, $res['bkashURL'], $this->safe($res));
    }

    public function execute(string $gatewayPaymentId): GatewayResult
    {
        return $this->map($this->post('execute', ['paymentID' => $gatewayPaymentId]), $gatewayPaymentId);
    }

    public function query(string $gatewayPaymentId): GatewayResult
    {
        return $this->map($this->post('status', ['paymentID' => $gatewayPaymentId]), $gatewayPaymentId);
    }

    public function refund(Payment $payment, string $amount, string $reason): GatewayResult
    {
        $res = $this->post('refund', [
            'paymentID' => $payment->gateway_payment_id,
            'trxID' => $payment->transaction_id,
            'amount' => $amount,
            'sku' => 'subscription',
            'reason' => substr($reason, 0, 255),
        ]);
        $ok = ($res['transactionStatus'] ?? null) === 'Completed';

        return new GatewayResult($ok ? 'completed' : 'failed', $payment->gateway_payment_id, $res['refundTrxID'] ?? null, $res['amount'] ?? null, $res['currency'] ?? null, null, null, $this->safe($res), $res['statusMessage'] ?? null);
    }

    private function map(array $res, string $paymentId): GatewayResult
    {
        $status = match ($res['transactionStatus'] ?? null) {
            'Completed' => 'completed',
            'Initiated', 'Pending Authorized', 'Authorized' => 'pending',
            'Cancelled' => 'cancelled',
            default => (isset($res['statusCode']) && $res['statusCode'] !== '0000') ? 'failed' : 'pending',
        };

        return new GatewayResult(
            $status, $res['paymentID'] ?? $paymentId, $res['trxID'] ?? null, $res['amount'] ?? null, $res['currency'] ?? null,
            $res['merchantInvoiceNumber'] ?? null, null, $this->safe($res), $res['statusMessage'] ?? $res['errorMessage'] ?? null,
        );
    }

    private function token(): string
    {
        return Cache::remember($this->tokenKey(), 3000, function () {
            try {
                $res = Http::baseUrl($this->config['base_url'])->timeout($this->config['timeout'])->acceptJson()
                    ->withHeaders(['username' => $this->config['username'], 'password' => $this->config['password']])
                    ->post($this->config['paths']['grant'], ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']]);
            } catch (ConnectionException $e) {
                throw new ProviderException('bkash', 'bKash is unreachable. Please try again.', true, null, $e);
            }
            $token = $res->json('id_token');
            if (! $res->successful() || ! $token) {
                Log::error('bKash token grant failed', ['status' => $res->status(), 'code' => $res->json('statusCode')]);
                throw new ProviderException('bkash', 'bKash authentication failed.', false, $res->status());
            }

            return $token;
        });
    }

    /** Token cache key per credential set, so changing credentials in the admin panel takes effect at once. */
    private function tokenKey(): string
    {
        return 'bkash:id_token:'.substr(hash('sha256', ($this->config['base_url'] ?? '').'|'.($this->config['app_key'] ?? '').'|'.($this->config['username'] ?? '')), 0, 16);
    }

    /** Admin "Test connection": asks bKash for a fresh token with the current credentials. */
    public function testConnection(): void
    {
        Cache::forget($this->tokenKey());
        $this->token();
    }

    private function post(string $pathKey, array $body): array
    {
        try {
            $res = Http::baseUrl($this->config['base_url'])->timeout($this->config['timeout'])->acceptJson()
                ->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => $this->config['app_key']])
                ->post($this->config['paths'][$pathKey], $body);
        } catch (ConnectionException $e) {
            throw new ProviderException('bkash', 'bKash is unreachable. Please try again.', true, null, $e);
        }
        if ($res->status() === 401) {
            Cache::forget($this->tokenKey());
        }
        if (! $res->successful()) {
            throw new ProviderException('bkash', 'bKash returned an error. Please try again.', $res->status() >= 500, $res->status());
        }

        return $res->json() ?? [];
    }

    private function safe(array $res): array
    {
        unset($res['id_token'], $res['refresh_token']);

        return $res;
    }
}
