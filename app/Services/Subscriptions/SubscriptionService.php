<?php

namespace App\Services\Subscriptions;

use App\Models\Order;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Notifier;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Subscription lifecycle (spec §9):
 *   trialing -> active -> past_due -> grace_period -> suspended -> expired
 *   cancelled (at period end) -> free plan
 * Failed payments never delete subdomains or mailbox data; suspension only blocks new creation.
 */
class SubscriptionService
{
    public function __construct(private AuditLogger $audit, private Notifier $notifier) {}

    public function startDefault(User $user): ?Subscription
    {
        $plan = Plan::where('is_default', true)->where('is_active', true)->first();
        if (! $plan) {
            return null;
        }

        return Subscription::create([
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'plan_id' => $plan->id,
            'interval' => 'free',
            'status' => 'active',
            'current_period_start' => now(),
        ]);
    }

    /** Activate, renew or change plan after a verified payment (or a free checkout). Idempotent per order. */
    public function applyPaidOrder(Order $order): Subscription
    {
        return DB::transaction(function () use ($order) {
            $user = $order->user;
            $current = $user->subscriptions()->whereIn('status', array_merge(Subscription::ENTITLED_STATUSES, ['suspended']))
                ->lockForUpdate()->latest('id')->first();

            if ($order->subscription_id && ($sub = Subscription::find($order->subscription_id)) && $sub->plan_id === $order->plan_id) {
                return $sub; // already applied
            }

            $isRenewal = $current && $current->plan_id === $order->plan_id && $current->interval === $order->interval;
            if ($isRenewal) {
                $from = $current->current_period_end && $current->current_period_end->isFuture() ? $current->current_period_end : now();
                $current->update([
                    'status' => 'active',
                    'current_period_start' => $current->current_period_start ?? now(),
                    'current_period_end' => $this->addInterval($from, $order->interval),
                    'grace_ends_at' => null, 'suspended_at' => null, 'renewal_attempts' => 0, 'cancel_at_period_end' => false,
                ]);
                $order->update(['subscription_id' => $current->id, 'kind' => 'renewal']);
                $this->audit->log('subscription.renewed', $current, ['order' => $order->reference], $user);
                $this->notifier->send($user, 'subscription_renewed', ['plan' => $current->plan->name, 'period_end' => $current->current_period_end->toDateString()]);

                return $current;
            }

            if ($current) {
                $current->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            }
            $plan = $order->plan;
            $trial = ! $current && $plan->trial_days > 0 && ! $user->subscriptions()->where('plan_id', $plan->id)->exists();
            $sub = Subscription::create([
                'user_id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'plan_id' => $plan->id,
                'interval' => $plan->is_free ? 'free' : $order->interval,
                'status' => 'active',
                'current_period_start' => now(),
                'current_period_end' => $plan->is_free ? null : $this->addInterval(now(), $order->interval),
            ]);
            $order->update(['subscription_id' => $sub->id, 'kind' => $current ? 'upgrade' : 'new']);
            $this->audit->log('subscription.activated', $sub, ['order' => $order->reference, 'replaced' => $current?->id], $user);
            $this->notifier->send($user, 'subscription_created', ['plan' => $plan->name, 'period_end' => optional($sub->current_period_end)->toDateString() ?? 'ongoing']);

            return $sub;
        });
    }

    public function startTrial(User $user, Plan $plan): Subscription
    {
        $current = $user->subscriptions()->whereIn('status', Subscription::ENTITLED_STATUSES)->latest('id')->first();
        $current?->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $sub = Subscription::create([
            'user_id' => $user->id, 'tenant_id' => $user->tenant_id, 'plan_id' => $plan->id, 'interval' => 'monthly',
            'status' => 'trialing', 'trial_ends_at' => now()->addDays($plan->trial_days),
            'current_period_start' => now(), 'current_period_end' => now()->addDays($plan->trial_days),
        ]);
        $this->audit->log('subscription.trial_started', $sub, ['plan' => $plan->slug], $user);

        return $sub;
    }

    public function cancel(Subscription $sub, User $actor, bool $atPeriodEnd = true): void
    {
        if ($atPeriodEnd && $sub->current_period_end) {
            $sub->update(['cancel_at_period_end' => true]);
        } else {
            $sub->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->startDefault($sub->user);
        }
        $this->audit->log('subscription.cancelled', $sub, ['at_period_end' => $atPeriodEnd], $actor);
    }

    public function resume(Subscription $sub, User $actor): void
    {
        $sub->update(['cancel_at_period_end' => false]);
        $this->audit->log('subscription.resumed', $sub, [], $actor);
    }

    /** Downgrades take effect at period end so the customer keeps what they paid for. */
    public function scheduleDowngrade(Subscription $sub, Plan $plan, User $actor): void
    {
        $sub->update(['pending_plan_id' => $plan->id]);
        $this->audit->log('subscription.downgrade_scheduled', $sub, ['to' => $plan->slug], $actor);
    }

    public function adminSetStatus(Subscription $sub, string $status, User $actor): void
    {
        $before = $sub->status;
        $sub->update(['status' => $status, 'suspended_at' => $status === 'suspended' ? now() : null]);
        $this->audit->log('subscription.status_set', $sub, ['before' => $before, 'after' => $status], $actor);
    }

    /** Daily lifecycle processing. Returns counts per transition. */
    public function processLifecycle(): array
    {
        $cfg = config('platform.billing');
        $counts = ['reminded' => 0, 'past_due' => 0, 'grace' => 0, 'suspended' => 0, 'expired' => 0, 'cancelled' => 0, 'downgraded' => 0];

        // Renewal reminders
        Subscription::with('plan', 'user')->where('status', 'active')->whereNotNull('current_period_end')
            ->whereBetween('current_period_end', [now(), now()->addDays($cfg['renewal_reminder_days'])])
            ->where('cancel_at_period_end', false)->each(function (Subscription $s) use (&$counts) {
                $key = 'renewal-reminder:'.$s->id.':'.$s->current_period_end->toDateString();
                if (Cache::add($key, 1, now()->addDays(30))) {
                    $this->notifier->send($s->user, 'subscription_expiring', ['plan' => $s->plan->name, 'period_end' => $s->current_period_end->toDateString()]);
                    $counts['reminded']++;
                }
            });

        // Period ended
        Subscription::with('plan', 'user', 'pendingPlan')->whereIn('status', ['active', 'trialing'])->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', now())->each(function (Subscription $s) use (&$counts) {
                if ($s->cancel_at_period_end) {
                    $s->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                    $this->startDefault($s->user);
                    $counts['cancelled']++;
                } elseif ($s->pending_plan_id && $s->pendingPlan?->is_free) {
                    $s->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                    $this->startDefault($s->user);
                    $counts['downgraded']++;
                } else {
                    $s->update(['status' => 'past_due']);
                    $this->notifier->send($s->user, 'subscription_past_due', ['plan' => $s->plan->name]);
                    $counts['past_due']++;
                }
                $this->audit->log('subscription.period_ended', $s, ['status' => $s->status]);
            });

        // Past due beyond retry window -> grace period
        Subscription::with('user')->where('status', 'past_due')->where('current_period_end', '<=', now()->subDays($cfg['past_due_days']))
            ->each(function (Subscription $s) use ($cfg, &$counts) {
                $s->update(['status' => 'grace_period', 'grace_ends_at' => now()->addDays($cfg['grace_days'])]);
                $this->notifier->send($s->user, 'grace_period', ['grace_ends_at' => $s->grace_ends_at->toDateString()]);
                $this->audit->log('subscription.grace_period', $s);
                $counts['grace']++;
            });

        // Grace over -> suspended (resources retained; creation blocked)
        Subscription::with('user')->where('status', 'grace_period')->where('grace_ends_at', '<=', now())
            ->each(function (Subscription $s) use (&$counts) {
                $s->update(['status' => 'suspended', 'suspended_at' => now()]);
                $this->notifier->send($s->user, 'suspension_warning');
                $this->audit->log('subscription.suspended', $s);
                $counts['suspended']++;
            });

        // Long suspended -> expired (still no automatic data deletion; admin decides)
        Subscription::where('status', 'suspended')->where('suspended_at', '<=', now()->subDays($cfg['suspended_retention_days']))
            ->each(function (Subscription $s) use (&$counts) {
                $s->update(['status' => 'expired']);
                $this->audit->log('subscription.expired', $s);
                $counts['expired']++;
            });

        return $counts;
    }

    public function addInterval(CarbonInterface $from, string $interval): CarbonInterface
    {
        return $interval === 'yearly' ? $from->copy()->addYearNoOverflow() : $from->copy()->addMonthNoOverflow();
    }
}
