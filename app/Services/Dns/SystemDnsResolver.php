<?php

namespace App\Services\Dns;

class SystemDnsResolver implements DnsResolver
{
    private const TYPES = ['A' => DNS_A, 'AAAA' => DNS_AAAA, 'CNAME' => DNS_CNAME, 'TXT' => DNS_TXT, 'MX' => DNS_MX, 'NS' => DNS_NS];

    public function lookup(string $name, string $type): array
    {
        $type = strtoupper($type);
        if (! isset(self::TYPES[$type])) {
            return [];
        }
        $records = @dns_get_record($name, self::TYPES[$type]) ?: [];

        return array_values(array_filter(array_map(fn ($r) => match ($type) {
            'A' => $r['ip'] ?? null,
            'AAAA' => $r['ipv6'] ?? null,
            'CNAME', 'NS' => isset($r['target']) ? strtolower(rtrim($r['target'], '.')) : null,
            'TXT' => isset($r['entries']) ? implode('', $r['entries']) : ($r['txt'] ?? null),
            'MX' => isset($r['target']) ? $r['pri'].' '.strtolower(rtrim($r['target'], '.')) : null,
        }, $records)));
    }
}
