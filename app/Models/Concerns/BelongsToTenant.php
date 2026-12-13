<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Resources the given user may see: own resources, or the whole tenant for reseller staff. */
    /** Only the user's own records (the customer dashboard and API are personal, also for staff). */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where($this->getTable().'.user_id', $user->id);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isStaff()) {
            return $query;
        }
        if ($user->isReseller() && $user->tenant_id) {
            return $query->where($this->getTable().'.tenant_id', $user->tenant_id);
        }

        return $query->where($this->getTable().'.user_id', $user->id);
    }
}
