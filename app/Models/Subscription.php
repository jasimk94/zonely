<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId;

    public const STATUSES = ['trialing', 'active', 'past_due', 'grace_period', 'suspended', 'cancelled', 'expired'];

    /** Statuses in which the customer may create new resources. */
    public const ENTITLED_STATUSES = ['trialing', 'active', 'past_due', 'grace_period'];

    protected $fillable = [
        'user_id', 'tenant_id', 'plan_id', 'pending_plan_id', 'interval', 'status', 'trial_ends_at', 'current_period_start',
        'current_period_end', 'grace_ends_at', 'cancelled_at', 'cancel_at_period_end', 'suspended_at', 'renewal_attempts',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime', 'current_period_start' => 'datetime', 'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'suspended_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function pendingPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'pending_plan_id');
    }

    public function isEntitled(): bool
    {
        return in_array($this->status, self::ENTITLED_STATUSES, true);
    }
}
