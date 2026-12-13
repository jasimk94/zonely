<?php

namespace App\Services\Domains;

use App\Exceptions\ServiceException;
use App\Models\CloudflareZone;
use App\Models\Domain;
use App\Models\DomainVerification;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\DnsResolver;
use App\Services\Notifications\Notifier;
use App\Services\Plans\EntitlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DomainService
{
    public function __construct(
        private DomainNameNormalizer $normalizer,
        private DnsResolver $resolver,
        private AuditLogger $audit,
        private Notifier $notifier,
        private EntitlementService $entitlements,
    ) {}

    /** Admin adds a platform-owned (parent) domain. Both services start OFF. */
    /** Like createPlatformDomain, but brings back a previously removed domain of the same name. */
    public function restoreOrCreatePlatformDomain(array $data, User $actor): Domain
    {
        $name = $this->normalizer->domain($data['name']);
        $old = Domain::onlyTrashed()->where('name', $name)->first();
        if (! $old) {
            return $this->createPlatformDomain($data, $actor);
        }
        $old->restore();
        $old->update(array_filter([
            'cloudflare_zone_id' => $data['cloudflare_zone_id'] ?? null,
            'status' => $data['status'] ?? 'pending',
        ], fn ($v) => $v !== null));
        $this->audit->log('domain.restored', $old, ['name' => $name], $actor);

        return $old->load('capabilities');
    }

    public function createPlatformDomain(array $data, User $actor): Domain
    {
        $name = $this->normalizer->domain($data['name']);
        $this->assertUnclaimed($name);

        return DB::transaction(function () use ($name, $data, $actor) {
            $zone = isset($data['cloudflare_zone_id']) ? CloudflareZone::find($data['cloudflare_zone_id']) : null;
            $domain = Domain::create(array_merge($this->settingsFrom($data), [
                'name' => $name,
                'unicode_name' => $this->normalizer->toUnicode($name),
                'ownership' => 'platform',
                'tenant_id' => $data['tenant_id'] ?? null,
                'cloudflare_zone_id' => $zone?->id,
                'dns_mode' => 'cloudflare',
                'dns_status' => $zone?->isActive() ? 'active' : 'pending',
                // Platform domains are verified through the authorized Cloudflare zone matching the name.
                'verification_status' => $zone && $this->zoneCovers($zone, $name) ? 'verified' : 'pending',
                'verified_at' => $zone && $this->zoneCovers($zone, $name) ? now() : null,
                'status' => $data['status'] ?? 'pending',
            ]));
            $domain->parentDomain()->create(['tagline' => $data['tagline'] ?? null]);
            $this->audit->log('domain.created', $domain, ['name' => $name, 'ownership' => 'platform'], $actor);

            return $domain->load('capabilities');
        });
    }

    public function updateSettings(Domain $domain, array $data, User $actor): Domain
    {
        $settings = $this->settingsFrom($data);
        if (array_key_exists('cloudflare_zone_id', $data)) {
            $zone = $data['cloudflare_zone_id'] ? CloudflareZone::find($data['cloudflare_zone_id']) : null;
            $settings['cloudflare_zone_id'] = $zone?->id;
            $settings['dns_status'] = $zone?->isActive() ? 'active' : 'pending';
            if ($zone && $domain->ownership === 'platform' && $this->zoneCovers($zone, $domain->name) && ! $domain->isVerified()) {
                $settings['verification_status'] = 'verified';
                $settings['verified_at'] = now();
            }
        }
        if (isset($data['status'])) {
            if (! in_array($data['status'], Domain::STATUSES, true)) {
                throw ServiceException::make('invalid_status', 'Invalid domain status.', 'status');
            }
            $settings['status'] = $data['status'];
        }
        if (array_key_exists('tenant_id', $data)) {
            $settings['tenant_id'] = $data['tenant_id'] ?: null;
        }
        $domain->fill($settings);
        $dirty = $domain->getDirty();
        $domain->save();
        if (array_key_exists('plan_ids', $data)) {
            $domain->plans()->sync(array_map('intval', (array) $data['plan_ids']));
            $dirty['plan_ids'] = $data['plan_ids'];
        }
        if (array_key_exists('tagline', $data)) {
            $domain->parentDomain()->updateOrCreate([], ['tagline' => $data['tagline']]);
        }
        if ($dirty) {
            $this->audit->log('domain.updated', $domain, ['changes' => $dirty], $actor);
        }

        return $domain;
    }

    /** Customer connects a domain they own (spec §8). Requires DNS TXT verification. */
    public function addCustomerDomain(User $user, string $input, string $dnsMode = 'manual', ?CloudflareZone $zone = null): Domain
    {
        $this->entitlements->assertWithinLimit($user, 'mail_domain.custom_max', 'custom domains');
        $name = $this->normalizer->domain($input);
        $this->assertUnclaimed($name);

        return DB::transaction(function () use ($user, $name, $zone) {
            $domain = Domain::create([
                'name' => $name,
                'unicode_name' => $this->normalizer->toUnicode($name),
                'ownership' => 'customer',
                'tenant_id' => $user->tenant_id,
                'owner_user_id' => $user->id,
                'dns_mode' => $zone ? 'cloudflare' : 'manual',
                'cloudflare_zone_id' => $zone?->id,
                'dns_status' => $zone?->isActive() ? 'active' : 'pending',
                'status' => 'pending',
                'verification_status' => 'pending',
            ]);
            $this->startVerification($domain);
            $this->audit->log('domain.customer_added', $domain, ['name' => $name], $user);
            $this->notifier->send($user, 'domain_added', ['domain' => $name]);

            return $domain;
        });
    }

    public function startVerification(Domain $domain): DomainVerification
    {
        $domain->verifications()->where('status', 'pending')->update(['status' => 'expired']);

        return $domain->verifications()->create([
            'method' => 'dns_txt',
            'record_name' => config('platform.domain_verification.record_prefix').'.'.$domain->name,
            'token' => 'zonely-verification='.Str::random(40),
            'status' => 'pending',
            'expires_at' => now()->addDays(config('platform.domain_verification.token_ttl_days')),
        ]);
    }

    public function checkVerification(Domain $domain, ?User $actor = null): bool
    {
        $verification = $domain->verifications()->where('status', 'pending')->latest()->first();
        if (! $verification) {
            return $domain->isVerified();
        }
        if ($verification->expires_at && $verification->expires_at->isPast()) {
            $verification->update(['status' => 'expired', 'last_checked_at' => now(), 'last_result' => 'Token expired; generate a new one.']);

            return false;
        }

        $values = $this->resolver->lookup($verification->record_name, 'TXT');
        $found = in_array($verification->token, array_map(fn ($v) => trim($v, '"'), $values), true);
        $verification->update([
            'last_checked_at' => now(),
            'last_result' => $found ? 'TXT record found.' : 'TXT record not found yet. DNS changes can take time to propagate.',
            'status' => $found ? 'verified' : 'pending',
            'verified_at' => $found ? now() : null,
        ]);

        if ($found) {
            // A domain may be verified for only one owner at a time.
            $this->assertUnclaimed($domain->name, $domain->id);
            $domain->update(['verification_status' => 'verified', 'verified_at' => now(), 'status' => $domain->status === 'pending' ? 'active' : $domain->status]);
            $this->audit->log('domain.verified', $domain, ['method' => 'dns_txt'], $actor);
            if ($domain->owner) {
                $this->notifier->send($domain->owner, 'domain_verified', ['domain' => $domain->name]);
            }
        }

        return $found;
    }

    private function assertUnclaimed(string $name, ?int $exceptId = null): void
    {
        $exists = Domain::withTrashed()->where('name', $name)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists();
        if ($exists) {
            throw ServiceException::make('domain_claimed', 'This domain is already registered on the platform.', 'name', 409);
        }
        // A subdomain of an existing platform domain cannot be claimed as a separate domain.
        $parts = explode('.', $name);
        while (count($parts) > 2) {
            array_shift($parts);
            $parent = implode('.', $parts);
            if (Domain::where('name', $parent)->where('ownership', 'platform')->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists()) {
                throw ServiceException::make('domain_claimed', 'This name belongs to a platform-managed domain.', 'name', 409);
            }
        }
    }

    private function zoneCovers(CloudflareZone $zone, string $name): bool
    {
        return $name === $zone->name || str_ends_with($name, '.'.$zone->name);
    }

    private function settingsFrom(array $data): array
    {
        $keys = ['customer_creation_enabled', 'max_subdomains', 'max_mailboxes', 'per_user_subdomain_limit', 'per_user_mailbox_limit',
            'per_tenant_subdomain_limit', 'per_tenant_mailbox_limit', 'subdomain_record_type', 'subdomain_default_target',
            'subdomain_proxied', 'subdomain_ttl', 'allow_custom_target', 'mail_provider_profile_id', 'notes'];
        $out = array_intersect_key($data, array_flip($keys));
        foreach (['max_subdomains', 'max_mailboxes', 'per_user_subdomain_limit', 'per_user_mailbox_limit', 'per_tenant_subdomain_limit', 'per_tenant_mailbox_limit', 'mail_provider_profile_id'] as $k) {
            if (array_key_exists($k, $out) && ($out[$k] === '' || $out[$k] === null)) {
                $out[$k] = null;
            }
        }
        if (isset($data['reserved_labels'])) {
            $labels = is_array($data['reserved_labels']) ? $data['reserved_labels'] : preg_split('/[\s,]+/', (string) $data['reserved_labels']);
            $out['reserved_labels'] = array_values(array_unique(array_filter(array_map(fn ($l) => strtolower(trim($l)), $labels))));
        }
        if (isset($out['subdomain_record_type'])) {
            $out['subdomain_record_type'] = strtoupper($out['subdomain_record_type']);
        }

        return $out;
    }
}
