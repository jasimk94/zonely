<?php

namespace App\Services\Plans;

use App\Exceptions\ServiceException;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\Plan;
use App\Models\Subdomain;
use App\Models\Subscription;
use App\Models\TempInbox;
use App\Models\User;

/**
 * Server-side plan entitlement checks. Used by web, API and jobs alike.
 */
class EntitlementService
{
    /** Current entitled subscription, or null when none (falls back to default free plan). */
    public function subscription(User $user): ?Subscription
    {
        return $user->subscriptions()
            ->whereIn('status', Subscription::ENTITLED_STATUSES)
            ->with('plan.features')
            ->latest('id')
            ->first();
    }

    public function plan(User $user): ?Plan
    {
        return $this->subscription($user)?->plan
            ?? Plan::with('features')->where('is_default', true)->where('is_active', true)->first();
    }

    /** True when the account's subscription is suspended/expired: no new resources may be created. */
    public function isBlocked(User $user): bool
    {
        if ($this->subscription($user)) {
            return false;
        }
        $latest = $user->subscriptions()->latest('id')->first();

        return $latest && in_array($latest->status, ['suspended'], true);
    }

    public function feature(User $user, string $key): mixed
    {
        $default = config("plans.features.{$key}.default");
        $plan = $this->plan($user);

        return $plan ? $plan->feature($key, $default) : $default;
    }

    public function allows(User $user, string $key): bool
    {
        return (bool) $this->feature($user, $key);
    }

    /** null = unlimited */
    public function limit(User $user, string $key): ?int
    {
        $v = $this->feature($user, $key);

        return $v === null ? null : (int) $v;
    }

    public function usage(User $user, string $key): int
    {
        return match ($key) {
            'subdomain.max' => Subdomain::where('user_id', $user->id)->whereIn('status', Subdomain::COUNTED_STATUSES)->count(),
            'mailbox.max' => Mailbox::where('user_id', $user->id)->whereIn('status', Mailbox::COUNTED_STATUSES)->count(),
            'temp_mail.max' => TempInbox::where('user_id', $user->id)->where('status', 'active')->where('expires_at', '>', now())->count(),
            'mail_domain.custom_max' => Domain::where('owner_user_id', $user->id)->where('ownership', 'customer')->count(),
            default => 0,
        };
    }

    public function assertAllowed(User $user, string $key, string $message): void
    {
        if ($this->isBlocked($user)) {
            throw ServiceException::make('subscription_suspended', 'Your subscription is suspended. Renew it to create new resources.', 'general', 402);
        }
        if (! $this->allows($user, $key)) {
            throw ServiceException::make('plan_not_permitted', $message, 'general', 403);
        }
    }

    public function assertWithinLimit(User $user, string $key, string $label): void
    {
        if ($this->isBlocked($user)) {
            throw ServiceException::make('subscription_suspended', 'Your subscription is suspended. Renew it to create new resources.', 'general', 402);
        }
        $limit = $this->limit($user, $key);
        if ($limit !== null && $this->usage($user, $key) >= $limit) {
            throw ServiceException::make('quota_exceeded', "You have reached your plan limit of {$limit} {$label}. Upgrade your plan to add more.", 'general', 403);
        }
    }

    /** Summary used by dashboards and the API. */
    public function summary(User $user): array
    {
        $out = [];
        foreach (config('plans.features') as $key => $def) {
            $row = ['label' => $def['label'], 'value' => $this->feature($user, $key)];
            if ($def['type'] === 'limit') {
                $row['used'] = $this->usage($user, $key);
            }
            $out[$key] = $row;
        }

        return $out;
    }
}
