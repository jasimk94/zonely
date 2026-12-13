<?php

namespace App\Services\Subdomains;

use App\Exceptions\ServiceException;
use App\Jobs\DeleteSubdomainDns;
use App\Jobs\ProvisionSubdomainDns;
use App\Jobs\SuspendSubdomainDns;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dns\TargetValidator;
use App\Services\Domains\DomainEligibilityService;
use App\Services\Plans\EntitlementService;
use App\Services\Wallet\WalletService;
use App\Support\Background;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class SubdomainService
{
    public function __construct(
        private DomainEligibilityService $eligibility,
        private EntitlementService $entitlements,
        private LabelValidator $labels,
        private TargetValidator $targets,
        private AuditLogger $audit,
        private WalletService $wallet,
    ) {}

    /**
     * Create a subdomain (spec §5.1). DNS is provisioned asynchronously by a queued job.
     * Idempotent per (user, idempotency key).
     */
    public function create(User $user, Domain $domain, string $label, ?string $recordType = null, ?string $target = null, ?string $idempotencyKey = null, int $years = 1): Subdomain
    {
        $scopedKey = $idempotencyKey ? hash('sha256', $user->id.'|'.$idempotencyKey) : null;
        if ($scopedKey && ($existing = Subdomain::withTrashed()->where('idempotency_key', $scopedKey)->first())) {
            return $existing;
        }

        if ($years < 1 || $years > 5) {
            throw ServiceException::make('invalid_term', 'Choose a registration period between 1 and 5 years.', 'years');
        }
        $label = $this->labels->validate($label, $domain);
        $fqdn = $label.'.'.$domain->name;

        [$type, $value, $proxied] = $this->resolveTarget($user, $domain, $recordType, $target, $fqdn);

        $subdomain = DB::transaction(function () use ($user, $domain, $label, $fqdn, $type, $value, $proxied, $scopedKey, $years) {
            // Serialize creation per domain so quota and uniqueness checks are race-free.
            Domain::whereKey($domain->id)->lockForUpdate()->first();
            $domain->refresh()->load(['capabilities', 'zone']);

            $this->eligibility->assertCanCreateSubdomain($user, $domain);

            if (Subdomain::withTrashed()->where('fqdn', $fqdn)->exists()) {
                throw ServiceException::make('label_taken', "{$fqdn} is already taken.", 'label', 409);
            }

            $subdomain = Subdomain::create([
                'domain_id' => $domain->id,
                'user_id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'label' => $label,
                'fqdn' => $fqdn,
                'record_type' => $type,
                'target' => $value,
                'proxied' => $proxied,
                'ttl' => $domain->subdomain_ttl ?: 1,
                'status' => 'pending',
                'idempotency_key' => $scopedKey,
                'purchased_at' => now(),
                'expires_at' => now()->addYears($years),
                'auto_renew' => true,
            ]);

            // Charge the wallet (if the domain is priced) in the same transaction: no charge without a domain, no domain without a charge.
            $price = DomainLifecycleService::priceFor($domain, $years);
            if (Money::compare($price, '0') > 0) {
                $this->wallet->debit($user, $price, "Domain registration: {$fqdn} ({$years} ".str('year')->plural($years).')', 'domain_register', $subdomain, 'domain_register:'.$subdomain->id);
            }
            $subdomain->update(['price_paid' => $price]);

            $this->audit->log('subdomain.created', $subdomain, ['fqdn' => $fqdn, 'type' => $type, 'target' => $value], $user);

            return $subdomain;
        });

        Background::dispatch(new ProvisionSubdomainDns($subdomain->id), true);

        return $subdomain->refresh();
    }

    public function updateTarget(User $actor, Subdomain $subdomain, ?string $recordType, string $target): Subdomain
    {
        if (! in_array($subdomain->status, ['active', 'failed'], true)) {
            throw ServiceException::make('not_editable', 'This domain cannot be changed in its current state.', 'general', 409);
        }
        $domain = $subdomain->domain;
        if (! $domain->subdomainEnabled() && ! $actor->isStaff()) {
            throw ServiceException::make('service_disabled', 'Domain service is disabled for this domain; existing domains are read-only.', 'general', 403);
        }
        [$type, $value, $proxied] = $this->resolveTarget($subdomain->user, $domain, $recordType, $target, $subdomain->fqdn, true);

        $before = $subdomain->only(['record_type', 'target']);
        $subdomain->update(['record_type' => $type, 'target' => $value, 'proxied' => $proxied, 'status' => 'pending', 'last_error' => null]);
        $this->audit->log('subdomain.target_updated', $subdomain, ['before' => $before, 'after' => compact('type', 'value')], $actor);
        Background::dispatch(new ProvisionSubdomainDns($subdomain->id));

        return $subdomain;
    }

    public function retry(User $actor, Subdomain $subdomain): void
    {
        if ($subdomain->status !== 'failed') {
            throw ServiceException::make('not_failed', 'Only failed domains can be retried.', 'general', 409);
        }
        $subdomain->update(['status' => 'pending', 'last_error' => null, 'provision_attempts' => 0]);
        $this->audit->log('subdomain.retry', $subdomain, [], $actor);
        Background::dispatch(new ProvisionSubdomainDns($subdomain->id));
    }

    public function delete(User $actor, Subdomain $subdomain): void
    {
        if ($subdomain->status === 'deleting') {
            return; // idempotent
        }
        $subdomain->update(['status' => 'deleting']);
        $this->audit->log('subdomain.delete_requested', $subdomain, ['fqdn' => $subdomain->fqdn], $actor);
        Background::dispatch(new DeleteSubdomainDns($subdomain->id));
    }

    public function suspend(User $actor, Subdomain $subdomain, string $reason = ''): void
    {
        if ($subdomain->status === 'suspended') {
            return;
        }
        $subdomain->update(['status' => 'suspended', 'last_error' => $reason ?: null]);
        $this->audit->log('subdomain.suspended', $subdomain, ['reason' => $reason], $actor);
        Background::dispatch(new SuspendSubdomainDns($subdomain->id));
    }

    public function resume(User $actor, Subdomain $subdomain): void
    {
        if (! in_array($subdomain->status, ['suspended', 'read_only'], true)) {
            throw ServiceException::make('not_suspended', 'Only suspended or read-only domains can be resumed.', 'general', 409);
        }
        if (! $actor->isStaff() && ! $subdomain->domain->subdomainEnabled()) {
            throw ServiceException::make('service_disabled', 'Domain service is disabled for this domain.', 'general', 403);
        }
        $subdomain->update(['status' => 'pending', 'last_error' => null, 'provision_attempts' => 0]);
        $this->audit->log('subdomain.resumed', $subdomain, [], $actor);
        Background::dispatch(new ProvisionSubdomainDns($subdomain->id));
    }

    /** Admin "migrate" policy: move a subdomain to another domain with the same label (if free). */
    public function migrate(User $actor, Subdomain $subdomain, Domain $target): bool
    {
        $newFqdn = $subdomain->label.'.'.$target->name;
        if (Subdomain::withTrashed()->where('fqdn', $newFqdn)->exists()) {
            return false;
        }
        $oldRecord = $subdomain->cloudflare_record_id;
        $oldZone = $subdomain->domain->zone;
        $oldFqdn = $subdomain->fqdn;
        $subdomain->update([
            'domain_id' => $target->id, 'fqdn' => $newFqdn, 'cloudflare_record_id' => null, 'status' => 'pending',
            'record_type' => $subdomain->record_type, 'proxied' => $target->subdomain_proxied,
        ]);
        if ($oldRecord && $oldZone) {
            Background::dispatch(new DeleteSubdomainDns($subdomain->id, $oldZone->id, $oldRecord, false));
        }
        $this->audit->log('subdomain.migrated', $subdomain, ['from' => $oldFqdn, 'to' => $newFqdn], $actor);
        Background::dispatch(new ProvisionSubdomainDns($subdomain->id));

        return true;
    }

    /**
     * Where a new name under this domain points when the customer gives no target:
     * the domain's own default → the platform default (SUBDOMAIN_DEFAULT_TARGET) → this site's
     * public host → the parent domain itself (a CNAME Cloudflare always accepts). The customer can
     * change it at any time in the DNS tab or by using their own nameservers.
     *
     * @return array{0:string,1:string}
     */
    public static function defaultTarget(Domain $domain): array
    {
        if ($domain->subdomain_default_target) {
            return [$domain->subdomain_record_type ?: 'CNAME', $domain->subdomain_default_target];
        }
        $platform = trim((string) config('platform.subdomain.default_target'));
        if ($platform !== '') {
            return [filter_var($platform, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 'A' : (filter_var($platform, FILTER_VALIDATE_IP) ? 'AAAA' : 'CNAME'), $platform];
        }
        $site = \App\Services\Mail\BuiltInMail::inboundUrl();
        if (\App\Services\Mail\BuiltInMail::isPublicUrl($site)) {
            $host = strtolower((string) parse_url($site, PHP_URL_HOST));
            if ($host !== $domain->name && ! str_ends_with($host, '.'.$domain->name)) {
                return ['CNAME', $host];
            }
        }

        return ['CNAME', $domain->name];
    }

    /**
     * Customers may point their domain anywhere when the admin allows it, or when the platform has
     * no hosting target of its own (then the default would only point back at the parent domain).
     */
    public static function customTargetAllowed(Domain $domain): bool
    {
        return (bool) $domain->allow_custom_target
            || (! $domain->subdomain_default_target && trim((string) config('platform.subdomain.default_target')) === '');
    }

    /** @return array{0:string,1:string,2:bool} */
    private function resolveTarget(User $user, Domain $domain, ?string $recordType, ?string $target, string $fqdn, bool $forUpdate = false): array
    {
        $customAllowed = self::customTargetAllowed($domain);
        $target = $target !== null ? trim($target) : null;

        if ($target === null || $target === '') {
            if ($forUpdate) {
                throw ServiceException::make('target_required', 'Enter a target.', 'target');
            }
            [$type, $value] = self::defaultTarget($domain);

            return [$type, $value, (bool) $domain->subdomain_proxied];
        }

        if (! $customAllowed) {
            throw ServiceException::make('custom_target_not_allowed', 'Custom targets are not available for this domain or plan.', 'target', 403);
        }
        $type = strtoupper($recordType ?: 'CNAME');
        if (! in_array($type, config('platform.subdomain.allowed_record_types'), true)) {
            throw ServiceException::make('unsupported_record_type', 'Record type must be A, AAAA or CNAME.', 'record_type');
        }

        return [$type, $this->targets->validate($type, $target, $fqdn), (bool) $domain->subdomain_proxied];
    }
}
