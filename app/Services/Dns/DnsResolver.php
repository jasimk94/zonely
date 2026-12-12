<?php

namespace App\Services\Dns;

interface DnsResolver
{
    /** @return string[] record values (A/AAAA addresses, CNAME targets, TXT strings, MX "prio host") */
    public function lookup(string $name, string $type): array;
}
