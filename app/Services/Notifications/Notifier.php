<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sends templated email + in-app notifications through the queue. */
class Notifier
{
    public const KEYS = [
        'welcome' => ['Welcome to {app}', 'Hi {name}, your account is ready. Verify your email to get started.'],
        'domain_verified' => ['Domain verified: {domain}', 'Ownership of {domain} has been verified.'],
        'domain_added' => ['Domain added: {domain}', '{domain} was added to your account. Complete verification to use it.'],
        'subdomain_created' => ['Subdomain ready: {fqdn}', 'Your subdomain {fqdn} has been provisioned.'],
        'subdomain_failed' => ['Subdomain provisioning failed: {fqdn}', 'We could not provision {fqdn}: {reason}. You can retry from your dashboard.'],
        'mailbox_created' => ['Mailbox ready: {address}', 'Your mailbox {address} is active.'],
        'mailbox_suspended' => ['Mailbox suspended: {address}', 'Your mailbox {address} has been suspended. {reason}'],
        'mailbox_quota' => ['Mailbox nearly full: {address}', '{address} is using {percent}% of its storage quota.'],
        'temp_inbox_expiring' => ['Temporary inbox expiring: {address}', '{address} expires at {expires_at}.'],
        'subscription_created' => ['Subscription active: {plan}', 'Your {plan} subscription is active until {period_end}.'],
        'subscription_renewed' => ['Subscription renewed: {plan}', 'Your {plan} subscription was renewed until {period_end}.'],
        'subscription_expiring' => ['Subscription renews soon', 'Your {plan} subscription ends on {period_end}. Renew to avoid interruption.'],
        'payment_success' => ['Payment received', 'We received your payment of {amount} {currency} (transaction {trx}).'],
        'payment_failed' => ['Payment failed', 'Your payment for order {reference} did not complete: {reason}.'],
        'invoice_generated' => ['Invoice {number}', 'Invoice {number} for {amount} {currency} is available in your billing area.'],
        'subscription_past_due' => ['Payment overdue', 'Your {plan} subscription payment is overdue. Please renew to keep your services.'],
        'grace_period' => ['Grace period started', 'Your subscription is in a grace period until {grace_ends_at}. Your services remain active; new creation may be limited.'],
        'suspension_warning' => ['Subscription suspended', 'Your subscription has been suspended. Existing resources are kept but new creation is blocked until you renew.'],
        'security_change' => ['Security change on your account', 'A security setting changed: {change}. If this was not you, reset your password immediately.'],
        'service_suspended' => ['Service suspended', 'A service on your account was suspended: {target}. Reason: {reason}'],
        'service_affected' => ['Change to {service} on {domain}', 'The {service} service on {domain} was turned off by the administrator. Your existing resources are now: {policy}.'],
    ];

    public function send(User $user, string $key, array $data = []): void
    {
        try {
            $user->notify(new PlatformNotification($key, $data));
        } catch (Throwable $e) {
            Log::error('Notification dispatch failed', ['key' => $key, 'user' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
