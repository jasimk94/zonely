<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'reference', 'user_id', 'tenant_id', 'plan_id', 'subscription_id', 'coupon_id', 'kind', 'interval', 'subtotal',
        'discount', 'tax', 'total', 'currency', 'price_snapshot', 'status', 'paid_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2',
            'price_snapshot' => 'array', 'paid_at' => 'datetime', 'expires_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Human description: "Starter · monthly" or "Account credit" for wallet top-ups. */
    public function title(): string
    {
        return $this->kind === 'wallet_topup' ? 'Account credit (top-up)' : ($this->plan?->name ?? 'Order').' · '.ucfirst((string) $this->interval);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
