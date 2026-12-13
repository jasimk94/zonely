<?php

namespace App\Services\Payments;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * bKash credentials (Tokenized Checkout or Checkout popup) managed in Admin → Payments → bKash. The app secret and the
 * password are stored encrypted (APP_KEY) and never sent back to the browser. When the admin turns
 * bKash on here, these settings replace the BKASH_* values from .env.
 */
class BkashSettings
{
    public const KEY = 'bkash';

    /** Standard API base URLs per bKash product and mode. Confirm with bKash during onboarding. */
    public const PRODUCT_BASE_URLS = [
        'tokenized' => [
            'sandbox' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta',
            'live' => 'https://tokenized.pay.bka.sh/v1.2.0-beta',
        ],
        'checkout' => [
            'sandbox' => 'https://checkout.sandbox.bka.sh/v1.2.0-beta',
            'live' => 'https://checkout.pay.bka.sh/v1.2.0-beta',
        ],
    ];

    public const PRODUCTS = [
        'tokenized' => ['Tokenized Checkout', 'Customer is sent to the bKash payment page and comes back automatically.'],
        'checkout' => ['Checkout (popup)', 'bKash payment window opens on this site (checkout.js).'],
    ];

    /** Kept for older callers: Tokenized Checkout URLs. */
    public const BASE_URLS = self::PRODUCT_BASE_URLS['tokenized'];

    public static function product(?string $value): string
    {
        return $value === 'checkout' ? 'checkout' : 'tokenized';
    }

    public static function raw(): array
    {
        return (array) Setting::get(self::KEY, []);
    }

    /** Safe view of the settings (no secrets). */
    public static function get(): array
    {
        $s = self::raw();

        return [
            'enabled' => (bool) ($s['enabled'] ?? false),
            'mode' => in_array($s['mode'] ?? null, ['sandbox', 'live'], true) ? $s['mode'] : 'sandbox',
            'product' => self::product($s['product'] ?? null),
            'base_url' => (string) ($s['base_url'] ?? ''),
            'app_key' => (string) ($s['app_key'] ?? ''),
            'username' => (string) ($s['username'] ?? ''),
            'has_app_secret' => ! empty($s['app_secret']),
            'has_password' => ! empty($s['password']),
            'tested_at' => $s['tested_at'] ?? null,
            'last_error' => $s['last_error'] ?? null,
        ];
    }

    public static function save(array $data, ?string $newSecret, ?string $newPassword): void
    {
        $current = self::raw();
        $value = [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'mode' => $data['mode'] === 'live' ? 'live' : 'sandbox',
            'product' => self::product($data['product'] ?? null),
            'base_url' => rtrim(trim((string) ($data['base_url'] ?? '')), '/'),
            'app_key' => trim((string) ($data['app_key'] ?? '')),
            'username' => trim((string) ($data['username'] ?? '')),
            'app_secret' => $newSecret !== null && $newSecret !== '' ? Crypt::encryptString($newSecret) : ($current['app_secret'] ?? null),
            'password' => $newPassword !== null && $newPassword !== '' ? Crypt::encryptString($newPassword) : ($current['password'] ?? null),
            // Credentials changed: the previous test result no longer applies.
            'tested_at' => null,
            'last_error' => null,
        ];
        Setting::put(self::KEY, $value);
    }

    public static function markTested(?string $error): void
    {
        $s = self::raw();
        $s['tested_at'] = now()->toIso8601String();
        $s['last_error'] = $error;
        Setting::put(self::KEY, $s);
    }

    public static function isComplete(): bool
    {
        $s = self::get();

        return $s['app_key'] !== '' && $s['username'] !== '' && $s['has_app_secret'] && $s['has_password'];
    }

    public static function isConfigured(): bool
    {
        return self::get()['enabled'] && self::isComplete();
    }

    /** Gateway config built from the admin settings (secrets decrypted). */
    public static function gatewayConfig(): array
    {
        $s = self::raw();
        $base = config('payments.gateways.bkash');
        $mode = ($s['mode'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';
        $product = self::product($s['product'] ?? null);

        return array_merge($base, [
            'driver' => 'bkash',
            'mode' => $mode,
            'product' => $product,
            'base_url' => ($s['base_url'] ?? '') !== '' ? $s['base_url'] : self::PRODUCT_BASE_URLS[$product][$mode],
            'app_key' => $s['app_key'] ?? null,
            'app_secret' => ! empty($s['app_secret']) ? Crypt::decryptString($s['app_secret']) : null,
            'username' => $s['username'] ?? null,
            'password' => ! empty($s['password']) ? Crypt::decryptString($s['password']) : null,
        ]);
    }

    /** Called at boot: when bKash is turned on in the admin panel, use those credentials. */
    public static function apply(): void
    {
        try {
            if (self::isConfigured()) {
                config(['payments.gateways.bkash' => self::gatewayConfig()]);
            }
        } catch (Throwable) {
            // database not ready (install / migrations) or APP_KEY changed: keep the .env settings
        }
    }

    /** Where payments currently go, for display. */
    public static function activeSource(): string
    {
        if (self::isConfigured()) {
            return 'admin';
        }

        return config('payments.gateways.bkash.driver') === 'fake' ? 'simulator' : 'env';
    }
}
