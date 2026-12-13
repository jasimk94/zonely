<?php

namespace App\Services\Mail;

use App\Models\Setting;

/** Settings of the built-in mail server (Admin → Mail server). */
class BuiltInMail
{
    public const KEY = 'mail_server';

    public static function settings(): array
    {
        return (array) Setting::get(self::KEY, []);
    }

    /** Storage per email account, in MB. */
    public static function storageMb(): int
    {
        return max(50, (int) (self::settings()['storage_mb'] ?? 1024));
    }
}
