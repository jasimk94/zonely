<?php

namespace App\Services\Dns;

use App\Exceptions\ProviderException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * In-memory/cache-backed provider used for local development and automated tests,
 * so the full provisioning flow can run without a live Cloudflare account.
 */
class FakeDnsProvider implements DnsProvider
{
    public static bool $failNext = false;

    public function createRecord(string $zoneId, DnsRecordData $record): DnsRecordData
    {
        $this->maybeFail();
        $records = $this->all($zoneId);
        foreach ($records as $r) {
            if ($r['type'] === $record->type && $r['name'] === $record->name && $record->type === 'CNAME') {
                throw new ProviderException('cloudflare', 'A record with that host already exists.', false, 400);
            }
        }
        $created = new DnsRecordData($record->type, $record->name, $record->content, $record->ttl, $record->proxied, $record->priority, Str::lower(Str::random(32)), $record->comment);
        $records[$created->id] = $created->toArray();
        $this->save($zoneId, $records);

        return $created;
    }

    public function updateRecord(string $zoneId, string $recordId, DnsRecordData $record): DnsRecordData
    {
        $this->maybeFail();
        $records = $this->all($zoneId);
        if (! isset($records[$recordId])) {
            throw new ProviderException('cloudflare', 'Record not found.', false, 404);
        }
        $updated = new DnsRecordData($record->type, $record->name, $record->content, $record->ttl, $record->proxied, $record->priority, $recordId, $record->comment);
        $records[$recordId] = $updated->toArray();
        $this->save($zoneId, $records);

        return $updated;
    }

    public function deleteRecord(string $zoneId, string $recordId): void
    {
        $this->maybeFail();
        $records = $this->all($zoneId);
        unset($records[$recordId]);
        $this->save($zoneId, $records);
    }

    public function getRecord(string $zoneId, string $recordId): ?DnsRecordData
    {
        $r = $this->all($zoneId)[$recordId] ?? null;

        return $r ? DnsRecordData::fromArray($r) : null;
    }

    public function listRecords(string $zoneId, array $filters = []): array
    {
        return collect($this->all($zoneId))
            ->filter(fn ($r) => (! isset($filters['type']) || $r['type'] === $filters['type']) && (! isset($filters['name']) || $r['name'] === $filters['name']))
            ->map(fn ($r) => DnsRecordData::fromArray($r))
            ->values()->all();
    }

    public function findRecord(string $zoneId, string $type, string $name): ?DnsRecordData
    {
        return $this->listRecords($zoneId, ['type' => $type, 'name' => $name])[0] ?? null;
    }

    /** All records across every zone (used by the fake resolver). */
    public static function allZones(): array
    {
        $zones = Cache::get('fake_dns:zones', []);
        $out = [];
        foreach ($zones as $zone) {
            foreach (Cache::get('fake_dns:'.$zone, []) as $r) {
                $out[] = $r;
            }
        }

        return $out;
    }

    private function all(string $zoneId): array
    {
        return Cache::get('fake_dns:'.$zoneId, []);
    }

    private function save(string $zoneId, array $records): void
    {
        Cache::forever('fake_dns:'.$zoneId, $records);
        $zones = Cache::get('fake_dns:zones', []);
        if (! in_array($zoneId, $zones, true)) {
            $zones[] = $zoneId;
            Cache::forever('fake_dns:zones', $zones);
        }
    }

    private function maybeFail(): void
    {
        if (self::$failNext) {
            self::$failNext = false;
            throw new ProviderException('cloudflare', 'Cloudflare is temporarily unavailable. We will retry automatically.', true, 503);
        }
    }
}
