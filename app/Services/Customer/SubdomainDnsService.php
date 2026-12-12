<?php

namespace App\Services\Customer;

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Models\DnsRecord;
use App\Models\Subdomain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsProviderFactory;
use App\Services\Dns\DnsRecordData;
use App\Services\Dns\TargetValidator;
use App\Services\Domains\DomainNameNormalizer;
use App\Services\Plans\EntitlementService;

/**
 * Customer-managed DNS records inside their own subdomain (spec §7.4, "only if permitted").
 * Records are confined to the subdomain's name space; MX changes require explicit confirmation.
 */
class SubdomainDnsService
{
    public function __construct(
        private DnsProviderFactory $factory,
        private TargetValidator $targets,
        private DomainNameNormalizer $normalizer,
        private EntitlementService $entitlements,
        private AuditLogger $audit,
    ) {}

    public function add(User $user, Subdomain $subdomain, array $data): DnsRecord
    {
        $this->assertAllowed($user, $subdomain);
        $type = strtoupper($data['type']);
        $name = $subdomain->fqdn;
        if (! empty($data['name']) && $data['name'] !== '@') {
            $label = $this->normalizer->label($data['name']);
            if (! $this->normalizer->isValidLabel($label) && ! preg_match('/^_[a-z0-9-]{1,62}$/', $label)) {
                throw ServiceException::make('invalid_name', 'Enter a valid host label or @.', 'name');
            }
            $name = $label.'.'.$subdomain->fqdn;
        }
        if ($type === 'CNAME' && $name === $subdomain->fqdn) {
            throw ServiceException::make('invalid_name', 'The domain itself already has its main record. Use a host label such as www.', 'name');
        }
        if ($type === 'MX' && empty($data['confirm_critical'])) {
            throw ServiceException::make('confirm_required', 'MX records change where email for this name is delivered. Tick the confirmation box to continue.', 'confirm_critical');
        }
        $content = $this->targets->validate($type, $data['content'], $name);
        if (DnsRecord::where('subdomain_id', $subdomain->id)->where('status', '!=', 'deleted')->count() >= 50) {
            throw ServiceException::make('quota_exceeded', 'A domain can have at most 50 DNS records.', 'general', 403);
        }

        $zone = $subdomain->domain->zone;
        $record = new DnsRecordData($type, $name, $content, (int) ($data['ttl'] ?? 1), false, $type === 'MX' ? (int) ($data['priority'] ?? 10) : null, null, 'customer:'.$subdomain->public_id);
        try {
            $created = $this->factory->forZone($zone)->createRecord($zone->zone_id, $record);
        } catch (ProviderException $e) {
            throw ServiceException::make('dns_provider_error', $e->safeMessage, 'general', 502);
        }
        $row = DnsRecord::create([
            'cloudflare_zone_id' => $zone->id, 'domain_id' => $subdomain->domain_id, 'subdomain_id' => $subdomain->id, 'created_by' => $user->id,
            'provider_record_id' => $created->id, 'type' => $type, 'name' => $name, 'content' => $content, 'ttl' => $created->ttl,
            'priority' => $created->priority, 'purpose' => 'custom', 'is_critical' => $type === 'MX', 'status' => 'active',
        ]);
        $this->audit->log('dns.record_created', $subdomain, ['type' => $type, 'name' => $name, 'content' => $content], $user);

        return $row;
    }

    /** Edit a record's content/TTL/priority in place (type and name stay the same). */
    public function update(User $user, Subdomain $subdomain, DnsRecord $record, array $data): DnsRecord
    {
        $this->assertAllowed($user, $subdomain);
        if ($record->subdomain_id !== $subdomain->id || $record->purpose !== 'custom' || $record->status !== 'active') {
            throw ServiceException::make('not_editable', 'This record cannot be edited.', 'general', 409);
        }
        if ($record->is_critical && empty($data['confirm_critical'])) {
            throw ServiceException::make('confirm_required', 'This record affects email delivery. Tick the confirmation box to continue.', 'confirm_critical');
        }
        $content = $this->targets->validate($record->type, (string) ($data['content'] ?? ''), $record->name);
        $ttl = (int) ($data['ttl'] ?? $record->ttl ?? 1);
        $priority = $record->type === 'MX' ? (int) ($data['priority'] ?? $record->priority ?? 10) : null;
        $zone = $subdomain->domain->zone;
        try {
            $updated = $this->factory->forZone($zone)->updateRecord($zone->zone_id, $record->provider_record_id, new DnsRecordData($record->type, $record->name, $content, $ttl, false, $priority, $record->provider_record_id, 'customer:'.$subdomain->public_id));
        } catch (ProviderException $e) {
            throw ServiceException::make('dns_provider_error', $e->safeMessage, 'general', 502);
        }
        $before = $record->only(['content', 'ttl', 'priority']);
        $record->update(['content' => $content, 'ttl' => $updated->ttl, 'priority' => $priority]);
        $this->audit->log('dns.record_updated', $subdomain, ['name' => $record->name, 'before' => $before, 'after' => ['content' => $content, 'ttl' => $ttl, 'priority' => $priority]], $user);

        return $record;
    }

    public function remove(User $user, Subdomain $subdomain, DnsRecord $record, bool $confirmed): void
    {
        $this->assertAllowed($user, $subdomain);
        if ($record->is_critical && ! $confirmed) {
            throw ServiceException::make('confirm_required', 'This record affects email delivery. Confirm to delete it.', 'confirm_critical');
        }
        $zone = $subdomain->domain->zone;
        if ($record->provider_record_id) {
            try {
                $this->factory->forZone($zone)->deleteRecord($zone->zone_id, $record->provider_record_id);
            } catch (ProviderException $e) {
                throw ServiceException::make('dns_provider_error', $e->safeMessage, 'general', 502);
            }
        }
        $record->update(['status' => 'deleted']);
        $this->audit->log('dns.record_deleted', $subdomain, ['type' => $record->type, 'name' => $record->name], $user);
    }

    private function assertAllowed(User $user, Subdomain $subdomain): void
    {
        if (! $user->isStaff() && ! $this->entitlements->allows($user, 'dns.manage')) {
            throw ServiceException::make('plan_not_permitted', 'Your plan does not include DNS record management.', 'general', 403);
        }
        if ($subdomain->status !== 'active') {
            throw ServiceException::make('not_active', 'DNS records can only be managed on active domains.', 'general', 409);
        }
        if ($subdomain->nameserver_mode === 'custom') {
            throw ServiceException::make('custom_nameservers', 'This domain uses custom nameservers, so its DNS is managed at those nameservers. Switch back to platform DNS to manage records here.', 'general', 409);
        }
        if (! $subdomain->domain->subdomainEnabled() && ! $user->isStaff()) {
            throw ServiceException::make('service_disabled', 'Domain service is disabled for this domain; records are read-only.', 'general', 403);
        }
    }
}
