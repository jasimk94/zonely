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
 * bKash adapter for both products:
 *  - tokenized: Tokenized Checkout. create returns bkashURL; the customer pays there and bKash
 *    redirects back to our callback.
 *  - checkout:  Checkout (popup). create returns a paymentID only; the customer pays in the bKash
 *    checkout.js window on our own page (route payments.bkash.checkout), which then calls our callback.
 * Either way the payment is executed and verified server-to-server. Base URL, credentials and paths
 * come from config (config/payments.php); confirm them against the current bKash documentation.
 */
class BkashGateway implements PaymentGateway
{
    /** Checkout (popup) endpoints. {paymentID} is filled in per call. */
    public const CHECKOUT_PATHS = [
        'grant' => '/checkout/token/grant',
        'refresh' => '/checkout/token/refresh',
        'create' => '/checkout/payment/create',
        'execute' => '/checkout/payment/execute/{paymentID}',
        'status' => '/checkout/payment/query/{paymentID}',
        'refund' => '/checkout/payment/refund',
    ];

    public function __construct(private array $config)
    {
        $this->config['product'] = ($config['product'] ?? 'tokenized') === 'checkout' ? 'checkout' : 'tokenized';
        if ($this->config['product'] === 'checkout') {
            $this->config['paths'] = array_merge(self::CHECKOUT_PATHS, (array) ($config['checkout_paths'] ?? []));
        }
        $this->config['timeout'] = $config['timeout'] ?? 30;
    }

    public function product(): string
    {
        return $this->config['product'];
    }

    /** sandbox or live, for the checkout.js script URL. */
    public function mode(): string
    {
        if (in_array($this->config['mode'] ?? null, ['sandbox', 'live'], true)) {
            return $this->config['mode'];
        }

        return str_contains((string) ($this->config['base_url'] ?? ''), 'sandbox') ? 'sandbox' : 'live';
    }

    public function scriptUrl(): string
    {
        return (string) ($this->config['script_urls'][$this->mode()] ?? '');
    }

    public function name(): string
    {
        return 'bkash';
    }

    public function create(Order $order, Payment $payment, string $callbackUrl): GatewayResult
    {
        if ($this->product() === 'checkout') {
            $res = $this->post('create', [
                'amount' => number_format((float) $order->total, 2, '.', ''),
                'currency' => $order->currency,
                'intent' => 'sale',
                'merchantInvoiceNumber' => $order->reference,
            ]);
            if (empty($res['paymentID'])) {
                throw new ProviderException('bkash', 'bKash could not start the payment. Please try again.', true, null, null, json_encode($this->safe($res)));
            }

            // Our page opens the bKash popup for this paymentID.
            return new GatewayResult('pending', $res['paymentID'], null, $res['amount'] ?? null, $res['currency'] ?? null, $res['merchantInvoiceNumber'] ?? null, route('payments.bkash.checkout', ['paymentId' => $res['paymentID']]), $this->safe($res));
        }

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

    /** Raw create response for the checkout.js page (createRequest needs the bKash payload). */
    public function checkoutPayload(Payment $payment): array
    {
        return array_intersect_key((array) $payment->gateway_response, array_flip(['paymentID', 'createTime', 'orgLogo', 'orgName', 'transactionStatus', 'amount', 'currency', 'intent', 'merchantInvoiceNumber']));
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
        $path = $this->config['paths'][$pathKey];
        $method = 'post';
        if (str_contains($path, '{paymentID}')) {
            // Checkout (popup) API: the payment id is part of the URL; query is a GET.
            $path = str_replace('{paymentID}', rawurlencode((string) ($body['paymentID'] ?? '')), $path);
            $body = [];
            $method = $pathKey === 'status' ? 'get' : 'post';
        }
        try {
            $req = Http::baseUrl($this->config['base_url'])->timeout($this->config['timeout'])->acceptJson()
                ->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => $this->config['app_key']]);
            $res = $method === 'get' ? $req->get($path) : $req->post($path, $body);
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
