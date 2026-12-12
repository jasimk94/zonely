<?php

namespace App\Services\Dns;

/** Resolves against records held by FakeDnsProvider plus explicit overrides (tests). */
class FakeDnsResolver implements DnsResolver
{
    public static array $overrides = [];

    public function lookup(string $name, string $type): array
    {
        $name = strtolower(rtrim($name, '.'));
        $type = strtoupper($type);
        if (isset(self::$overrides[$type][$name])) {
            return (array) self::$overrides[$type][$name];
        }
        $out = [];
        foreach (FakeDnsProvider::allZones() as $r) {
            if ($r['name'] === $name && $r['type'] === $type) {
                $out[] = $type === 'MX' ? ($r['priority'] ?? 10).' '.$r['content'] : $r['content'];
            }
        }

        return $out;
    }
}
