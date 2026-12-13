<?php

namespace App\Services\Branding;

use App\Models\Setting;

/** Site branding (Admin → System → Branding): name, logo, favicon, colours, support email. */
class Branding
{
    public const KEY = 'branding';

    public static function get(): array
    {
        $s = (array) Setting::get(self::KEY, []);

        return [
            'name' => (string) ($s['name'] ?? '') ?: config('app.name'),
            'logo_path' => $s['logo_path'] ?? null,
            'favicon_path' => $s['favicon_path'] ?? null,
            'primary' => self::hex($s['primary'] ?? null, '#4F46E5'),
            'accent' => self::hex($s['accent'] ?? null, '#0EA5E9'),
            'support_email' => (string) ($s['support_email'] ?? '') ?: config('platform.seller.email'),
        ];
    }

    public static function save(array $values): void
    {
        Setting::put(self::KEY, array_merge((array) Setting::get(self::KEY, []), $values));
    }

    /** Values shared with every view as $brand. */
    public static function forViews(): array
    {
        $b = self::get();

        return [
            'name' => $b['name'],
            'logo' => $b['logo_path'] ? asset('storage/'.$b['logo_path']) : null,
            'favicon' => $b['favicon_path'] ? asset('storage/'.$b['favicon_path']) : null,
            'primary' => $b['primary'],
            'accent' => $b['accent'],
            'support_email' => $b['support_email'],
            'tenant_id' => null,
            'is_white_label' => false,
        ];
    }

    private static function hex(?string $value, string $default): string
    {
        return $value && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $default;
    }
}
