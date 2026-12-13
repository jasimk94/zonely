<?php

namespace App\Services\Domains;

use App\Exceptions\ServiceException;
use App\Models\Domain;
use App\Models\DomainCapability;
use App\Models\Mailbox;
use App\Models\Subdomain;
use App\Models\TempInbox;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Mail\BuiltInMail;
use App\Services\Mail\MailboxService;
use App\Services\Notifications\Notifier;
use App\Services\Subdomains\SubdomainService;
use Illuminate\Support\Facades\DB;

/**
 * Admin-controlled, independent per-domain service switches (spec §4.2, §4.3).
 * Turning one service off never touches the other. Existing resources are never silently
 * deleted; they follow the explicitly selected policy.
 */
class DomainCapabilityService
{
    public const BULK_ACTIONS = [
        'enable_subdomain' => ['subdomain_enabled' => true],
        'enable_mail' => ['mail_enabled' => true],
        'enable_both' => ['subdomain_enabled' => true, 'mail_enabled' => true],
        'disable_subdomain' => ['subdomain_enabled' => false],
        'disable_mail' => ['mail_enabled' => false],
        'disable_both' => ['subdomain_enabled' => false, 'mail_enabled' => false],
    ];

    public const SUBDOMAIN_POLICIES = ['keep_active', 'read_only', 'suspend', 'migrate'];

    public const MAIL_POLICIES = ['keep_active', 'read_only', 'suspend'];

    public function __construct(
        private AuditLogger $audit,
        private Notifier $notifier,
        private SubdomainService $subdomains,
        private MailboxService $mailboxes,
    ) {}

    /**
     * @param  array  $changes  subset of subdomain_enabled, mail_enabled, temp_mail_enabled, mailbox_enabled, forwarding_enabled
     * @param  array  $options  subdomain_off_policy, mail_off_policy, migrate_to_domain_id
     * @return array summary of what changed
     */
    public function update(Domain $domain, array $changes, array $options, User $actor): array
    {
        $allowed = ['subdomain_enabled', 'mail_enabled', 'temp_mail_enabled', 'mailbox_enabled', 'forwarding_enabled'];
        $changes = array_map(fn ($v) => (bool) $v, array_intersect_key($changes, array_flip($allowed)));

        $subPolicy = $options['subdomain_off_policy'] ?? null;
        $mailPolicy = $options['mail_off_policy'] ?? null;
        if ($subPolicy !== null && ! in_array($subPolicy, self::SUBDOMAIN_POLICIES, true)) {
            throw ServiceException::make('invalid_policy', 'Invalid domain retention policy.', 'subdomain_off_policy');
        }
        if ($mailPolicy !== null && ! in_array($mailPolicy, self::MAIL_POLICIES, true)) {
            throw ServiceException::make('invalid_policy', 'Invalid mail retention policy. Mail migration must be done manually with the provider.', 'mail_off_policy');
        }
        $migrateTo = null;
        if ($subPolicy === 'migrate') {
            $migrateTo = Domain::with('capabilities')->find($options['migrate_to_domain_id'] ?? 0);
            if (! $migrateTo || $migrateTo->id === $domain->id || ! $migrateTo->subdomainEnabled() || ! $migrateTo->zone) {
                throw ServiceException::make('invalid_migration_target', 'Choose an active, domain-service-enabled target domain for migration.', 'migrate_to_domain_id');
            }
        }

        return DB::transaction(function () use ($domain, $changes, $subPolicy, $mailPolicy, $migrateTo, $actor) {
            /** @var DomainCapability $caps */
            $caps = DomainCapability::where('domain_id', $domain->id)->lockForUpdate()->firstOrCreate(['domain_id' => $domain->id]);
            $before = $caps->only(array_keys($caps->getAttributes()));

            $caps->fill($changes);
            // Turning Mail on with no product chosen yet: offer email accounts and forwarding by default.
            if (($changes['mail_enabled'] ?? false) && ! $caps->getOriginal('mail_enabled')
                && ! array_intersect_key($changes, array_flip(['temp_mail_enabled', 'mailbox_enabled', 'forwarding_enabled']))
                && ! $caps->temp_mail_enabled && ! $caps->mailbox_enabled && ! $caps->forwarding_enabled) {
                $caps->mailbox_enabled = true;
                $caps->forwarding_enabled = true;
            }
            if ($subPolicy) {
                $caps->subdomain_off_policy = $subPolicy;
            }
            if ($mailPolicy) {
                $caps->mail_off_policy = $mailPolicy;
            }
            $dirty = $caps->getDirty();
            $caps->save();

            $summary = ['domain' => $domain->name, 'changes' => $dirty, 'affected' => []];

            if (array_key_exists('subdomain_enabled', $dirty) && $dirty['subdomain_enabled'] === false) {
                $summary['affected']['subdomains'] = $this->applySubdomainPolicy($domain, $caps->subdomain_off_policy, $actor, $migrateTo);
            }
            if (array_key_exists('mail_enabled', $dirty) && $dirty['mail_enabled'] === false) {
                $summary['affected']['mail'] = $this->applyMailPolicy($domain, $caps->mail_off_policy, $actor);
            }
            if (array_key_exists('mail_enabled', $dirty) && $dirty['mail_enabled'] === true) {
                // Built-in mail server + automatic Cloudflare Email Routing, once the change is committed.
                DB::afterCommit(fn () => BuiltInMail::enableForDomain($domain->fresh(), $actor));
            }

            if ($dirty !== []) {
                $this->audit->log('domain.capabilities_updated', $domain, [
                    'before' => array_intersect_key($before, $dirty),
                    'after' => $dirty,
                    'affected' => $summary['affected'],
                ], $actor);
            }
            $domain->unsetRelation('capabilities');

            return $summary;
        });
    }

    /** Confirmation summary shown before a bulk action is applied (spec §4.3). */
    public function previewBulk(array $domainIds, string $action): array
    {
        $domains = Domain::with('capabilities')->whereIn('id', $domainIds)->get();
        $changes = self::BULK_ACTIONS[$action] ?? null;
        $rows = [];
        $willChange = 0;
        foreach ($domains as $d) {
            $diff = [];
            if ($changes) {
                foreach ($changes as $k => $v) {
                    if ((bool) $d->capabilities?->{$k} !== $v) {
                        $diff[$k] = $v;
                    }
                }
            }
            $willChange += $diff ? 1 : 0;
            $rows[] = ['id' => $d->id, 'name' => $d->name, 'changes' => $diff,
                'existing_subdomains' => isset($diff['subdomain_enabled']) && ! $diff['subdomain_enabled'] ? $d->subdomains()->whereIn('status', Subdomain::COUNTED_STATUSES)->count() : 0,
                'existing_mail' => isset($diff['mail_enabled']) && ! $diff['mail_enabled'] ? Mailbox::whereHas('mailDomain', fn ($q) => $q->where('domain_id', $d->id))->whereIn('status', Mailbox::COUNTED_STATUSES)->count() : 0,
            ];
        }

        return ['action' => $action, 'selected' => $domains->count(), 'will_change' => $willChange, 'domains' => $rows];
    }

    public function bulk(array $domainIds, string $action, array $options, User $actor): array
    {
        $results = [];
        $domains = Domain::whereIn('id', $domainIds)->get();

        if (isset(self::BULK_ACTIONS[$action])) {
            foreach ($domains as $domain) {
                $results[] = $this->update($domain, self::BULK_ACTIONS[$action], $options, $actor);
            }
        } elseif ($action === 'pause' || $action === 'reactivate') {
            $status = $action === 'pause' ? 'paused' : 'active';
            foreach ($domains as $domain) {
                $before = $domain->status;
                $domain->update(['status' => $status]);
                $this->audit->log('domain.status_changed', $domain, ['before' => $before, 'after' => $status, 'bulk' => true], $actor);
                $results[] = ['domain' => $domain->name, 'status' => $status];
            }
        } elseif ($action === 'assign_plans') {
            $planIds = array_map('intval', $options['plan_ids'] ?? []);
            foreach ($domains as $domain) {
                $domain->plans()->sync($planIds);
                $this->audit->log('domain.plans_assigned', $domain, ['plan_ids' => $planIds, 'bulk' => true], $actor);
                $results[] = ['domain' => $domain->name, 'plans' => $planIds];
            }
        } else {
            throw ServiceException::make('invalid_action', 'Unknown bulk action.', 'action');
        }

        $this->audit->log('domain.bulk_action', null, ['action' => $action, 'domain_ids' => $domainIds, 'count' => count($results)], $actor);

        return $results;
    }

    private function applySubdomainPolicy(Domain $domain, string $policy, User $actor, ?Domain $migrateTo): array
    {
        $subs = Subdomain::with('user')->where('domain_id', $domain->id)->whereIn('status', ['active', 'pending', 'failed'])->get();
        $count = 0;
        foreach ($subs as $sub) {
            match ($policy) {
                'read_only' => $sub->update(['status' => 'read_only']),
                'suspend' => $this->subdomains->suspend($actor, $sub, 'Domain service disabled for '.$domain->name),
                'migrate' => $this->subdomains->migrate($actor, $sub, $migrateTo),
                default => null,
            };
            $count++;
        }
        $this->notifyOwners($subs->pluck('user')->unique('id'), 'Subdomain', $domain, $policy);

        return ['policy' => $policy, 'count' => $count];
    }

    private function applyMailPolicy(Domain $domain, string $policy, User $actor): array
    {
        $mailDomainId = $domain->mailDomain?->id;
        if (! $mailDomainId) {
            return ['policy' => $policy, 'count' => 0];
        }
        $mailboxes = Mailbox::with('user')->where('mail_domain_id', $mailDomainId)->whereIn('status', ['active', 'pending', 'failed'])->get();
        foreach ($mailboxes as $mb) {
            match ($policy) {
                'read_only' => $mb->update(['status' => 'read_only']),
                'suspend' => $this->mailboxes->suspend($actor, $mb, 'Mail service disabled for '.$domain->name),
                default => null,
            };
        }
        $temp = TempInbox::with('user')->where('mail_domain_id', $mailDomainId)->where('status', 'active');
        $tempUsers = (clone $temp)->get()->pluck('user')->filter();
        if ($policy === 'suspend') {
            (clone $temp)->update(['status' => 'suspended']);
        }
        $this->notifyOwners($mailboxes->pluck('user')->merge($tempUsers)->unique('id'), 'Mail', $domain, $policy);

        return ['policy' => $policy, 'count' => $mailboxes->count(), 'temp_inboxes' => $tempUsers->count()];
    }

    private function notifyOwners($users, string $service, Domain $domain, string $policy): void
    {
        $label = ['keep_active' => 'still active', 'read_only' => 'read-only', 'suspend' => 'suspended', 'migrate' => 'migrated to another domain'][$policy] ?? $policy;
        foreach ($users->filter() as $user) {
            $this->notifier->send($user, 'service_affected', ['service' => $service, 'domain' => $domain->name, 'policy' => $label]);
        }
    }
}
