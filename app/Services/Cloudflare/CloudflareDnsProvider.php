<?php

namespace App\Services\Cloudflare;

use App\Exceptions\ProviderException;
use App\Services\Dns\DnsProvider;
use App\Services\Dns\DnsRecordData;

class CloudflareDnsProvider implements DnsProvider
{
    public function __construct(private CloudflareClient $client) {}

    public function createRecord(string $zoneId, DnsRecordData $record): DnsRecordData
    {
        return $this->map($this->client->createDnsRecord($zoneId, $this->payload($record)));
    }

    public function updateRecord(string $zoneId, string $recordId, DnsRecordData $record): DnsRecordData
    {
        return $this->map($this->client->updateDnsRecord($zoneId, $recordId, $this->payload($record)));
    }

    public function deleteRecord(string $zoneId, string $recordId): void
    {
        try {
            $this->client->deleteDnsRecord($zoneId, $recordId);
        } catch (ProviderException $e) {
            if (! $e->isNotFound()) {
                throw $e;
            }
        }
    }

    public function getRecord(string $zoneId, string $recordId): ?DnsRecordData
    {
        try {
            return $this->map($this->client->getDnsRecord($zoneId, $recordId));
        } catch (ProviderException $e) {
            if ($e->isNotFound()) {
                return null;
            }
            throw $e;
        }
    }

    public function listRecords(string $zoneId, array $filters = []): array
    {
        return array_map(fn ($r) => $this->map($r), $this->client->listDnsRecords($zoneId, $filters));
    }

    public function findRecord(string $zoneId, string $type, string $name): ?DnsRecordData
    {
        return $this->listRecords($zoneId, ['type' => $type, 'name' => $name])[0] ?? null;
    }

    private function payload(DnsRecordData $r): array
    {
        $p = ['type' => $r->type, 'name' => $r->name, 'content' => $r->content, 'ttl' => $r->ttl];
        if (in_array($r->type, ['A', 'AAAA', 'CNAME'], true)) {
            $p['proxied'] = $r->proxied;
        }
        if ($r->priority !== null) {
            $p['priority'] = $r->priority;
        }
        if ($r->comment) {
            $p['comment'] = substr($r->comment, 0, 100);
        }

        return $p;
    }

    private function map(array $r): DnsRecordData
    {
        return new DnsRecordData(
            $r['type'], strtolower($r['name']), (string) $r['content'], (int) ($r['ttl'] ?? 1), (bool) ($r['proxied'] ?? false),
            isset($r['priority']) ? (int) $r['priority'] : null, $r['id'] ?? null, $r['comment'] ?? null,
        );
    }
}
