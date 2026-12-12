<?php

namespace App\Services\Dns;

/** DNS control layer contract. Cloudflare is the production implementation. */
interface DnsProvider
{
    public function createRecord(string $zoneId, DnsRecordData $record): DnsRecordData;

    public function updateRecord(string $zoneId, string $recordId, DnsRecordData $record): DnsRecordData;

    /** Deleting a record that no longer exists must succeed (idempotent). */
    public function deleteRecord(string $zoneId, string $recordId): void;

    public function getRecord(string $zoneId, string $recordId): ?DnsRecordData;

    /** @return DnsRecordData[] */
    public function listRecords(string $zoneId, array $filters = []): array;

    /** Find an existing record (used to make provisioning idempotent after partial failures). */
    public function findRecord(string $zoneId, string $type, string $name): ?DnsRecordData;
}
