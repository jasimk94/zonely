<?php

namespace App\Services\Registrar;

use App\Exceptions\ProviderException;
use App\Services\Dns\DnsResolver;

/** Default: no registrar connected. Nameservers are read from public DNS; changes are manual. */
class NullRegistrar implements RegistrarInterface
{
    public function __construct(private DnsResolver $resolver) {}

    public function isAvailable(): bool
    {
        return false;
    }

    public function getNameservers(string $domain): array
    {
        return $this->resolver->lookup($domain, 'NS');
    }

    public function setNameservers(string $domain, array $nameservers): void
    {
        throw new ProviderException('registrar', 'No registrar API is connected. Change nameservers at your registrar.', false);
    }
}
