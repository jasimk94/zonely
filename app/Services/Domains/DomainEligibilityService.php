<?php

namespace App\Services\Domains;

use App\Exceptions\ServiceException;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\TempInbox;
use App\Models\User;
use App\Services\Plans\EntitlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The single source of truth for "may this customer use this domain for this service?".
 * The pickers (UI + API) and every create endpoint go through here, so hiding a button is
 * never the only protection.
 */
class DomainEligibilityService
{
    public const SERVICE_SUBDOMAIN = 'subdomain';
    public const SERVICE_MAIL = 'mail';

    public const MAIL_PRODUCTS = ['temp_mail', 'mailbox', 'forwarding'];

    public function __construct(private EntitlementService $entitlements) {}

    /** Domains the user may pick in the Subdomain section. */
    public function subdomainDomains(User $user): Collection
    {
        if (! $this->entitlements->allows($user, 'subdomain.enabled') || $this->entitlements->isBlocked($user)) {
            return collect();
        }

        return $this->baseQuery($user)
            ->whereHas('capabilities', fn ($q) => $q->where('subdomain_enabled', true))
            ->where('dns_mode', 'cloudflare')
            ->whereHas('zone', fn ($q) => $q->where('status', 'active'))
            ->with(['capabilities', 'parentDomain', 'plans'])
            ->orderBy('name')->get()
            ->filter(fn (Domain $d) => $this->planEligible($user, $d) && $this->subdomainCapacityError($user, $d) === null)
            ->values();
    }

    /** Domains the user may pick in the Mail section, optionally for one product type. */
    public function mailDomains(User $user, ?string $product = null): Collection
    {
        if ($this->entitlements->isBlocked($user)) {
            return collect();
        }

        return $this->baseQuery($user)
            ->whereHas('capabilities', fn ($q) => $q->where('mail_enabled', true))
            ->whereHas('mailDomain', fn ($q) => $q->where('status', 'active')
                ->whereHas('provider', fn ($p) => $p->where('is_active', true)))
            ->with(['capabilities', 'mailDomain.provider', 'plans'])
            ->orderBy('name')->get()
            ->filter(function (Domain $d) use ($user, $product) {
                if (! $this->planEligible($user, $d)) {
                    return false;
                }
                $products = $this->availableMailProducts($user, $d);
                if ($product !== null) {
                    return in_array($product, $products, true);
                }

                return $products !== [];
            })
            ->values();
    }

    /** Mail product types available on a domain for this user (domain switch + provider support + plan). */
    public function availableMailProducts(User $user, Domain $domain): array
    {
        $caps = $domain->capabilities;
        $provider = $domain->mailDomain?->provider;
        if (! $caps?->mail_enabled || ! $provider) {
            return [];
        }
        $out = [];
        if ($caps->temp_mail_enabled && $provider->supports('temp_mail') && $this->entitlements->limit($user, 'temp_mail.max') !== 0) {
            $out[] = 'temp_mail';
        }
        if ($caps->mailbox_enabled && $provider->supports('mailbox') && $this->entitlements->limit($user, 'mailbox.max') !== 0) {
            $out[] = 'mailbox';
        }
        if ($caps->forwarding_enabled && $provider->supports('forwarding') && $this->entitlements->allows($user, 'mail.forwarding')) {
            $out[] = 'forwarding';
        }

        return $out;
    }

    /** Throws a ServiceException describing exactly why subdomain creation is not allowed. */
    public function assertCanCreateSubdomain(User $user, Domain $domain): void
    {
        $domain->loadMissing(['capabilities', 'zone']);
        $this->assertCommon($user, $domain);

        if (! $domain->capabilities?->subdomain_enabled) {
            throw ServiceException::make('service_disabled', 'Domain service is not enabled for this domain.', 'domain', 403);
        }
        if ($domain->dns_mode !== 'cloudflare' || ! $domain->zone || ! $domain->zone->isActive()) {
            throw ServiceException::make('dns_unavailable', 'DNS automation is not active for this domain.', 'domain', 409);
        }
        $this->entitlements->assertAllowed($user, 'subdomain.enabled', 'Your plan does not include domains.');
        $this->assertPlanEligible($user, $domain);
        $this->entitlements->assertWithinLimit($user, 'subdomain.max', 'subdomains');
        if ($error = $this->subdomainCapacityError($user, $domain)) {
            throw ServiceException::make('domain_quota_exceeded', $error, 'domain', 403);
        }
    }

    public function assertCanCreateMail(User $user, Domain $domain, string $product): void
    {
        if (! in_array($product, self::MAIL_PRODUCTS, true)) {
            throw ServiceException::make('invalid_product', 'Unknown mail product type.', 'type');
        }
        $domain->loadMissing(['capabilities', 'mailDomain.provider']);
        $this->assertCommon($user, $domain);

        if (! $domain->capabilities?->mail_enabled) {
            throw ServiceException::make('service_disabled', 'Mail service is not enabled for this domain.', 'domain', 403);
        }
        $mailDomain = $domain->mailDomain;
        if (! $mailDomain || $mailDomain->status !== 'active' || ! $mailDomain->provider?->is_active) {
            throw ServiceException::make('mail_provider_unavailable', 'No active mail provider is configured for this domain.', 'domain', 409);
        }
        $flag = $product.'_enabled';
        if (! $domain->capabilities->{$flag} || ! $mailDomain->provider->supports($product)) {
            throw ServiceException::make('product_disabled', 'This mail product is not available on this domain.', 'type', 403);
        }
        $this->assertPlanEligible($user, $domain);

        match ($product) {
            'temp_mail' => $this->entitlements->assertWithinLimit($user, 'temp_mail.max', 'active temporary inboxes'),
            'mailbox' => $this->entitlements->assertWithinLimit($user, 'mailbox.max', 'mailboxes'),
            'forwarding' => $this->entitlements->assertAllowed($user, 'mail.forwarding', 'Your plan does not include forwarding addresses.'),
        };
        if ($product === 'forwarding') {
            $this->entitlements->assertWithinLimit($user, 'mailbox.max', 'mail addresses');
        }
        if ($product !== 'temp_mail' && ($error = $this->mailboxCapacityError($user, $domain))) {
            throw ServiceException::make('domain_quota_exceeded', $error, 'domain', 403);
        }
    }

    /** Checks for guests on the public temporary-mail page (no plan). */
    public function assertGuestTempMail(Domain $domain): void
    {
        $domain->loadMissing(['capabilities', 'mailDomain.provider']);
        if (! $domain->isActive() || ! $domain->isVerified() || ! $domain->customer_creation_enabled) {
            throw ServiceException::make('domain_unavailable', 'This domain is not available.', 'domain', 403);
        }
        if (! $domain->capabilities?->mail_enabled || ! $domain->capabilities->temp_mail_enabled) {
            throw ServiceException::make('service_disabled', 'Temporary mail is not enabled for this domain.', 'domain', 403);
        }
        if (! $domain->mailDomain || $domain->mailDomain->status !== 'active' || ! $domain->mailDomain->provider?->supports('temp_mail')) {
            throw ServiceException::make('mail_provider_unavailable', 'Temporary mail is unavailable on this domain.', 'domain', 409);
        }
        if ($domain->ownership !== 'platform' || $domain->tenant_id !== null) {
            throw ServiceException::make('domain_unavailable', 'This domain is not available.', 'domain', 403);
        }
    }

    public function guestTempMailDomains(): Collection
    {
        return Domain::query()
            ->where('status', 'active')->where('verification_status', 'verified')
            ->where('customer_creation_enabled', true)
            ->where('ownership', 'platform')->whereNull('tenant_id')
            ->whereHas('capabilities', fn ($q) => $q->where('mail_enabled', true)->where('temp_mail_enabled', true))
            ->whereHas('mailDomain', fn ($q) => $q->where('status', 'active'))
            ->whereDoesntHave('plans')
            ->with('mailDomain.provider')->orderBy('name')->get()
            ->filter(fn (Domain $d) => $d->mailDomain->provider?->is_active && $d->mailDomain->provider->supports('temp_mail'))
            ->values();
    }

    /** Domains this user can see at all (platform domains, their tenant's domains, their own domains). */
    public function visibleTo(User $user): Builder
    {
        return Domain::query()->where(function (Builder $q) use ($user) {
            $q->where(fn ($p) => $p->where('ownership', 'platform')->whereNull('tenant_id'));
            if ($user->tenant_id) {
                $q->orWhere(fn ($t) => $t->where('ownership', 'platform')->where('tenant_id', $user->tenant_id));
            }
            $q->orWhere(fn ($c) => $c->where('ownership', 'customer')->where('owner_user_id', $user->id));
        });
    }

    private function baseQuery(User $user): Builder
    {
        return $this->visibleTo($user)
            ->where('status', 'active')
            ->where('verification_status', 'verified')
            ->where('customer_creation_enabled', true);
    }

    private function assertCommon(User $user, Domain $domain): void
    {
        if (! $user->isActive()) {
            throw ServiceException::make('account_suspended', 'Your account is suspended.', 'general', 403);
        }
        if (! $this->visibleTo($user)->whereKey($domain->id)->exists()) {
            // Do not reveal whether a domain exists for another tenant.
            throw ServiceException::make('domain_not_found', 'Domain not found.', 'domain', 404);
        }
        if (! $domain->isActive()) {
            throw ServiceException::make('domain_inactive', 'This domain is not active.', 'domain', 409);
        }
        if (! $domain->isVerified()) {
            throw ServiceException::make('domain_unverified', 'This domain has not been verified.', 'domain', 409);
        }
        if (! $domain->customer_creation_enabled) {
            throw ServiceException::make('creation_disabled', 'New creation is currently disabled for this domain.', 'domain', 403);
        }
    }

    private function planEligible(User $user, Domain $domain): bool
    {
        $rules = $domain->relationLoaded('plans') ? $domain->plans : $domain->plans()->get();
        if ($rules->isEmpty()) {
            return true;
        }
        $plan = $this->entitlements->plan($user);

        return $plan !== null && $rules->contains('id', $plan->id);
    }

    private function assertPlanEligible(User $user, Domain $domain): void
    {
        if (! $this->planEligible($user, $domain)) {
            throw ServiceException::make('plan_not_eligible', 'Your plan cannot use this domain. Upgrade to a plan that includes it.', 'domain', 403);
        }
    }

    public function subdomainCapacityError(User $user, Domain $domain): ?string
    {
        $base = Subdomain::where('domain_id', $domain->id)->whereIn('status', Subdomain::COUNTED_STATUSES);
        if ($domain->max_subdomains !== null && (clone $base)->count() >= $domain->max_subdomains) {
            return 'No more domains can be registered on this parent domain.';
        }
        $perUser = $this->perUserLimit($user, $domain, 'max_subdomains_per_user') ?? $domain->per_user_subdomain_limit;
        if ($perUser !== null && (clone $base)->where('user_id', $user->id)->count() >= $perUser) {
            return "You can create at most {$perUser} domain(s) on this parent domain.";
        }
        if ($domain->per_tenant_subdomain_limit !== null && $user->tenant_id
            && (clone $base)->where('tenant_id', $user->tenant_id)->count() >= $domain->per_tenant_subdomain_limit) {
            return 'Your organization has reached its domain limit on this parent domain.';
        }

        return null;
    }

    public function mailboxCapacityError(User $user, Domain $domain): ?string
    {
        $mailDomainId = $domain->mailDomain?->id;
        $base = Mailbox::where('mail_domain_id', $mailDomainId)->whereIn('status', Mailbox::COUNTED_STATUSES);
        if ($domain->max_mailboxes !== null && (clone $base)->count() >= $domain->max_mailboxes) {
            return 'This domain has no mailbox capacity left.';
        }
        $perUser = $this->perUserLimit($user, $domain, 'max_mailboxes_per_user') ?? $domain->per_user_mailbox_limit;
        if ($perUser !== null && (clone $base)->where('user_id', $user->id)->count() >= $perUser) {
            return "You can create at most {$perUser} mail address(es) on this domain.";
        }
        if ($domain->per_tenant_mailbox_limit !== null && $user->tenant_id
            && (clone $base)->where('tenant_id', $user->tenant_id)->count() >= $domain->per_tenant_mailbox_limit) {
            return 'Your organization has reached its mailbox limit on this domain.';
        }

        return null;
    }

    private function perUserLimit(User $user, Domain $domain, string $column): ?int
    {
        $plan = $this->entitlements->plan($user);
        if (! $plan) {
            return null;
        }
        $rule = ($domain->relationLoaded('plans') ? $domain->plans : $domain->plans()->get())->firstWhere('id', $plan->id);
        $v = $rule?->pivot?->{$column};

        return $v === null ? null : (int) $v;
    }

    /** Count of active temp inboxes on a domain (for admin dashboards). */
    public function tempInboxCount(Domain $domain): int
    {
        return TempInbox::where('mail_domain_id', $domain->mailDomain?->id)->where('status', 'active')->count();
    }
}
