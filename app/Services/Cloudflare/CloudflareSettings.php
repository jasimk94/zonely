<?php

namespace App\Services\Cloudflare;

use App\Models\Setting;
use Throwable;

/**
 * Cloudflare mode chosen in Admin → Cloudflare: "real" (live API) or "test" (simulator, no calls).
 * When the admin has chosen a mode it replaces CLOUDFLARE_DRIVER from .env.
 */
class CloudflareSettings
{
    public const KEY = 'cloudflare';

    public static function mode(): ?string
    {
        try {
            $mode = ((array) Setting::get(self::KEY, []))['mode'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return in_array($mode, ['real', 'test'], true) ? $mode : null;
    }

    public static function setMode(string $mode): void
    {
        Setting::put(self::KEY, array_merge((array) Setting::get(self::KEY, []), ['mode' => $mode === 'test' ? 'test' : 'real']));
        self::apply();
    }

    public static function isReal(): bool
    {
        return config('services.cloudflare.driver') !== 'fake';
    }

    /** Called at boot. */
    public static function apply(): void
    {
        if ($mode = self::mode()) {
            config(['services.cloudflare.driver' => $mode === 'test' ? 'fake' : 'cloudflare']);
        }
    }
}
