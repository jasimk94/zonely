<?php

namespace App\Services\MailProviders;

use App\Exceptions\ProviderException;
use App\Models\MailProviderProfile;

class MailProviderManager
{
    public const DRIVERS = [
        'local_inbound' => LocalInboundProvider::class,
        'local_mail' => LocalMailProvider::class,
        'http_api' => HttpApiMailProvider::class,
    ];

    public function for(MailProviderProfile $profile): MailProviderInterface
    {
        $class = self::DRIVERS[$profile->driver] ?? null;
        if (! $class) {
            throw new ProviderException('mail', 'Unknown mail provider driver.', false);
        }

        return new $class($profile);
    }
}
