<?php

namespace App\Services\Mail;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Website SMTP server configured in Admin → Settings → SMTP. The password is stored encrypted
 * (APP_KEY) and never sent back to the browser. When enabled, it becomes the default mailer for
 * platform notifications and the outgoing server for webmail.
 */
class SmtpSettings
{
    public const KEY = 'smtp';

    public static function get(): array
    {
        $s = (array) Setting::get(self::KEY, []);

        return [
            'enabled' => (bool) ($s['enabled'] ?? false),
            'host' => (string) ($s['host'] ?? ''),
            'port' => (int) ($s['port'] ?? 587),
            'encryption' => (string) ($s['encryption'] ?? 'tls'), // tls (STARTTLS) | ssl | none
            'username' => (string) ($s['username'] ?? ''),
            'has_password' => ! empty($s['password']),
            'from_address' => (string) ($s['from_address'] ?? ''),
            'from_name' => (string) ($s['from_name'] ?? ''),
            'timeout' => (int) ($s['timeout'] ?? 20),
            'tested_at' => $s['tested_at'] ?? null,
            'last_error' => $s['last_error'] ?? null,
        ];
    }

    public static function save(array $data, ?string $newPassword): void
    {
        $current = (array) Setting::get(self::KEY, []);
        $value = [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'host' => trim((string) $data['host']),
            'port' => (int) $data['port'],
            'encryption' => $data['encryption'],
            'username' => trim((string) ($data['username'] ?? '')),
            'password' => $newPassword !== null && $newPassword !== '' ? Crypt::encryptString($newPassword) : ($current['password'] ?? null),
            'from_address' => strtolower(trim((string) $data['from_address'])),
            'from_name' => trim((string) ($data['from_name'] ?? '')),
            'timeout' => (int) ($data['timeout'] ?? 20),
            'tested_at' => $current['tested_at'] ?? null,
            'last_error' => $current['last_error'] ?? null,
        ];
        if (! empty($data['clear_password'])) {
            $value['password'] = null;
        }
        Setting::put(self::KEY, $value);
    }

    public static function markTested(?string $error): void
    {
        $current = (array) Setting::get(self::KEY, []);
        $current['tested_at'] = now()->toIso8601String();
        $current['last_error'] = $error;
        Setting::put(self::KEY, $current);
    }

    public static function isConfigured(): bool
    {
        $s = self::get();

        return $s['enabled'] && $s['host'] !== '' && $s['from_address'] !== '';
    }

    /** Builds the Laravel mailer config array for the stored server (password decrypted in memory only). */
    public static function mailerConfig(): array
    {
        $s = (array) Setting::get(self::KEY, []);
        $password = null;
        if (! empty($s['password'])) {
            try {
                $password = Crypt::decryptString($s['password']);
            } catch (Throwable) {
                $password = null; // APP_KEY changed: password must be re-entered
            }
        }
        $enc = $s['encryption'] ?? 'tls';

        return [
            'transport' => 'smtp',
            'scheme' => $enc === 'ssl' ? 'smtps' : 'smtp',
            'host' => $s['host'] ?? '',
            'port' => (int) ($s['port'] ?? 587),
            'username' => ($s['username'] ?? '') ?: null,
            'password' => $password,
            'timeout' => (int) ($s['timeout'] ?? 20),
            'require_tls' => $enc === 'tls',
            'auto_tls' => $enc !== 'none',
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST),
        ];
    }

    /** Called at boot: point the default mailer at the admin SMTP server when it is enabled. */
    public static function apply(): void
    {
        try {
            if (! self::isConfigured()) {
                return;
            }
            $s = self::get();
            config([
                'mail.mailers.platform_smtp' => self::mailerConfig(),
                'mail.default' => 'platform_smtp',
                'mail.from.address' => $s['from_address'],
                'mail.from.name' => $s['from_name'] ?: config('app.name'),
            ]);
        } catch (Throwable) {
            // database not ready (install / migrations): keep the .env mailer
        }
    }

    /** Mailer for webmail outbound: always the admin SMTP server (never the log/array mailer). */
    public static function mailerName(): ?string
    {
        if (! self::isConfigured()) {
            return null;
        }
        config(['mail.mailers.platform_smtp' => self::mailerConfig()]);

        return 'platform_smtp';
    }
}
