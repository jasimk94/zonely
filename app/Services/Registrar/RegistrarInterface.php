<?php

namespace App\Services\Registrar;

/**
 * Registrar integration boundary (spec §7.5, §8). Domain registration, renewal, transfer and
 * registrar-level nameserver changes are NOT possible through Cloudflare DNS records; they require
 * a registrar API. Implement this interface for the chosen registrar in a later phase.
 */
interface RegistrarInterface
{
    public function isAvailable(): bool;

    /** @return string[] current registrar-level nameservers, if the registrar exposes them */
    public function getNameservers(string $domain): array;

    public function setNameservers(string $domain, array $nameservers): void;
}
