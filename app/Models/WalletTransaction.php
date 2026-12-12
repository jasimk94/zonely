<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Immutable wallet ledger entry. Balance changes only through App\Services\Wallet\WalletService. */
class WalletTransaction extends Model
{
    use HasPublicId;

    protected $fillable = [
        'user_id', 'type', 'amount', 'balance_after', 'status', 'description', 'service', 'reference_type', 'reference_id',
        'order_id', 'payment_id', 'created_by', 'idempotency_key', 'meta',
    ];

    protected $hidden = ['id', 'user_id', 'reference_id', 'order_id', 'payment_id', 'created_by', 'idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $tx) {
            if ($tx->isDirty(['amount', 'balance_after', 'user_id', 'type'])) {
                throw new \LogicException('Wallet transactions are immutable.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function isCredit(): bool
    {
        return (float) $this->amount > 0;
    }
}
