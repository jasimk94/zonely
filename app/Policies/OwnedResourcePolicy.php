<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant isolation for customer resources (subdomains, mailboxes, temp inboxes, invoices, tickets,
 * subscriptions, orders). Owners see their own; reseller admins see their tenant; staff need permission.
 */
class OwnedResourcePolicy
{
    public function view(User $user, Model $resource): bool
    {
        if ($user->isStaff()) {
            return $user->hasPermission('customers.view') || $user->hasPermission('customers.manage');
        }
        if ((int) $resource->user_id === $user->id) {
            return true;
        }

        return $user->isReseller() && $user->tenant_id && (int) $resource->tenant_id === (int) $user->tenant_id;
    }

    public function update(User $user, Model $resource): bool
    {
        if ($user->isStaff()) {
            return $user->hasPermission('customers.manage');
        }
        if (! $user->isActive()) {
            return false;
        }

        return (int) $resource->user_id === $user->id
            || ($user->isReseller() && $user->tenant_id && (int) $resource->tenant_id === (int) $user->tenant_id);
    }

    public function delete(User $user, Model $resource): bool
    {
        return $this->update($user, $resource);
    }
}
