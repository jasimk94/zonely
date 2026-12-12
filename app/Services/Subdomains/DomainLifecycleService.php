<?php

namespace App\Services\Subdomains;

use App\Exceptions\ServiceException;
use App\Jobs\ApplySubdomainNameservers;
use App\Jobs\ProvisionSubdomainDns;
use App\Jobs\SuspendSubdomainDns;
use App\Models\Domain;
use App\Models\Subdomain;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Notifier;
use App\Services\Plans\EntitlementService;
use App\Services\Wallet\WalletService;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customer domain lifecycle: price, renewal, auto-renew, expiry and nameserver delegation.
 * ("Domain" in the customer panel = a name registered under a platform domain.)
 */
class DomainLifecycleService
{
    public const MAX_TERM_YEARS = 5;

    public const MAX_EXPIRY_YEARS = 10;

    public function __construct(
        private WalletService $wallet,
        private EntitlementService $entitlements,
        private AuditLogger $audit,
        private Notifier $notifier,
    ) {}

    public static function yearlyPrice(Domain $domain): string
    {
        return Money::normalize((string) ($domain->capabilities?->domain_price_yearly ?? '0'));
    }

    public static function priceFor(Domain $domain, int $years): string
    {
        return Money::mul(self::yearlyPrice($domain), $years);
    }

    public function renew(User $actor, Subdomain $subdomain, int $years, ?string $idempotencyKey = null): Subdomain
    {
        if ($years < 1 || $years > self::MAX_TERM_YEARS) {
            throw ServiceException::make('invalid_term', 'Choose a renewal period between 1 and '.self::MAX_TERM_YEARS.' years.', 'years');
        }
        if (in_array($subdomain->status, ['deleting', 'failed'], true)) {
            throw ServiceException::make('not_renewable', 'This domain cannot be renewed in its current state.', 'general', 409);
        }
        if ($subdomain->status === 'suspended' && ! $actor->isStaff() && $subdomain->last_error && str_contains($subdomain->last_error, 'administrator')) {
            throw ServiceException::make('admin_suspended', 'This domain was suspended by an administrator. Contact support.', 'general', 403);
        }
        $domain = $subdomain->domain()->with('capabilities')->first();
        if (! $actor->isStaff() && ! $domain->subdomainEnabled()) {
            throw ServiceException::make('service_disabled', 'Domain service is disabled for this domain, so it cannot be renewed right now.', 'general', 403);
        }

        return DB::transaction(function () use ($actor, $subdomain, $years, $domain, $idempotencyKey) {
            $subdomain = Subdomain::whereKey($subdomain->id)->lockForUpdate()->first();
            $base = $subdomain->expires_at && $subdomain->expires_at->isFuture() ? $subdomain->expires_at->copy() : now();
            $newExpiry = $base->addYears($years);
            if ($newExpiry->gt(now()->addYears(self::MAX_EXPIRY_YEARS))) {
                throw ServiceException::make('term_too_long', 'A domain can be renewed up to '.self::MAX_EXPIRY_YEARS.' years ahead.', 'years');
            }
            $price = self::priceFor($domain, $years);
            $key = $idempotencyKey ? 'domain_renew:'.$subdomain->id.':'.hash('sha256', $idempotencyKey) : null;
            if (Money::compare($price, '0') > 0) {
                $this->wallet->debit($subdomain->user, $price, "Domain renewal: {$subdomain->fqdn} ({$years} ".Str::plural('year', $years).')', 'domain_renew', $subdomain, $key);
            }
            $wasExpired = $subdomain->status === 'expired';
            $subdomain->update(['expires_at' => $newExpiry, 'renewed_at' => now()] + ($wasExpired ? ['status' => 'pending', 'last_error' => null, 'provision_attempts' => 0] : []));
            $this->audit->log('domain.renewed', $subdomain, ['years' => $years, 'price' => $price, 'expires_at' => $newExpiry->toDateString()], $actor);
            if ($wasExpired) {
                ProvisionSubdomainDns::dispatch($subdomain->id)->afterCommit();
            }

            return $subdomain;
        });
    }

    public function setAutoRenew(User $actor, Subdomain $subdomain, bool $on): void
    {
        $subdomain->update(['auto_renew' => $on]);
        $this->audit->log('domain.auto_renew_'.($on ? 'on' : 'off'), $subdomain, [], $actor);
    }

    /** @param array<int,string>|null $nameservers null = use platform DNS */
    public function setNameservers(User $actor, Subdomain $subdomain, ?array $nameservers): Subdomain
    {
        if ($subdomain->status !== 'active') {
            throw ServiceException::make('not_active', 'Nameservers can only be changed on an active domain.', 'general', 409);
        }
        if (! $actor->isStaff() && ! $subdomain->domain->subdomainEnabled()) {
            throw ServiceException::make('service_disabled', 'Domain service is disabled for this domain; settings are read-only.', 'general', 403);
        }
        if ($nameservers === null) {
            if ($subdomain->nameserver_mode === 'platform') {
                return $subdomain;
            }
            $subdomain->update(['nameserver_mode' => 'platform', 'nameservers' => null, 'status' => 'pending']);
            $this->audit->log('domain.nameservers_reset', $subdomain, [], $actor);
            ApplySubdomainNameservers::dispatch($subdomain->id);

            return $subdomain;
        }

        if (! $actor->isStaff() && ! $this->entitlements->allows($actor, 'dns.manage')) {
            throw ServiceException::make('plan_not_permitted', 'Your plan does not include custom nameservers. Upgrade to use your own DNS.', 'general', 403);
        }
        $clean = [];
        foreach ($nameservers as $ns) {
            $ns = rtrim(strtolower(trim((string) $ns)), '.');
            if ($ns === '') {
                continue;
            }
            if (! preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $ns)) {
                throw ServiceException::make('invalid_nameserver', "'{$ns}' is not a valid nameserver hostname.", 'nameservers');
            }
            if ($ns === $subdomain->fqdn || str_ends_with($ns, '.'.$subdomain->fqdn)) {
                throw ServiceException::make('invalid_nameserver', 'Nameservers inside the domain itself need glue records, which are not supported. Use external nameservers.', 'nameservers');
            }
            $clean[$ns] = $ns;
        }
        $clean = array_values($clean);
        if (count($clean) < 2 || count($clean) > 6) {
            throw ServiceException::make('invalid_nameserver', 'Enter between 2 and 6 nameservers.', 'nameservers');
        }
        $subdomain->update(['nameserver_mode' => 'custom', 'nameservers' => $clean, 'status' => 'pending']);
        $this->audit->log('domain.nameservers_custom', $subdomain, ['nameservers' => $clean], $actor);
        ApplySubdomainNameservers::dispatch($subdomain->id);

        return $subdomain;
    }

    /**
     * Scheduled daily: renewal reminders, auto-renew from the wallet, and expiry.
     * Expired domains lose their DNS but are kept (renewable) — nothing is deleted automatically.
     */
    public function processExpirations(): array
    {
        $counts = ['reminded' => 0, 'auto_renewed' => 0, 'expired' => 0];

        Subdomain::with('user')->whereIn('status', ['active', 'suspended'])->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays(14)])->each(function (Subdomain $s) use (&$counts) {
                foreach ([14, 7, 1] as $days) {
                    if ($s->expires_at->lte(now()->addDays($days)) && Cache::add("domain-reminder:{$s->id}:{$days}:".$s->expires_at->toDateString(), 1, now()->addDays(20))) {
                        $this->notifier->send($s->user, 'domain_expiring', ['fqdn' => $s->fqdn, 'expires_at' => $s->expires_at->toDateString(), 'auto_renew' => $s->auto_renew ? 'on' : 'off']);
                        $counts['reminded']++;
                        break;
                    }
                }
            });

        Subdomain::with('user', 'domain.capabilities')->whereIn('status', ['active', 'pending', 'suspended'])->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())->each(function (Subdomain $s) use (&$counts) {
                if ($s->auto_renew && $s->status !== 'suspended') {
                    try {
                        $this->renew($s->user, $s, 1, 'auto:'.$s->expires_at->toDateString());
                        $this->notifier->send($s->user, 'domain_renewed', ['fqdn' => $s->fqdn, 'expires_at' => $s->refresh()->expires_at->toDateString()]);
                        $counts['auto_renewed']++;

                        return;
                    } catch (ServiceException $e) {
                        // fall through to expiry (e.g. insufficient balance)
                    }
                }
                $s->update(['status' => 'expired', 'last_error' => 'Expired on '.$s->expires_at->toDateString().'. Renew to restore DNS.']);
                $this->audit->log('domain.expired', $s);
                SuspendSubdomainDns::dispatch($s->id);
                $this->notifier->send($s->user, 'domain_expired', ['fqdn' => $s->fqdn]);
                $counts['expired']++;
            });

        return $counts;
    }
}
