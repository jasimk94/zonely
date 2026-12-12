<?php

namespace App\Services\Wallet;

use App\Exceptions\ServiceException;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Wallet balance + immutable ledger. Every balance change:
 *  - locks the user row (no lost updates / double spend under concurrency),
 *  - writes exactly one ledger entry with the resulting balance,
 *  - is idempotent when an idempotency key is given (replayed callbacks / double submits).
 */
class WalletService
{
    public const MIN_TOPUP = '10.00';

    public const MAX_TOPUP = '50000.00';

    public function __construct(private AuditLogger $audit) {}

    public function balance(User $user): string
    {
        return Money::normalize((string) User::whereKey($user->id)->value('balance'));
    }

    public function credit(User $user, string $amount, string $description, string $service, ?Model $reference = null, ?string $idempotencyKey = null, array $extra = []): WalletTransaction
    {
        $amount = Money::normalize($amount);
        if (Money::compare($amount, '0') <= 0) {
            throw ServiceException::make('invalid_amount', 'The amount must be greater than zero.', 'amount');
        }

        return $this->apply($user, $amount, 'credit', $description, $service, $reference, $idempotencyKey, $extra);
    }

    /** Deducts from the balance or throws insufficient_balance (HTTP 402). Never goes negative. */
    public function debit(User $user, string $amount, string $description, string $service, ?Model $reference = null, ?string $idempotencyKey = null, array $extra = []): WalletTransaction
    {
        $amount = Money::normalize($amount);
        if (Money::compare($amount, '0') <= 0) {
            throw ServiceException::make('invalid_amount', 'The amount must be greater than zero.', 'amount');
        }

        return $this->apply($user, Money::sub('0', $amount), 'debit', $description, $service, $reference, $idempotencyKey, $extra);
    }

    /** Admin manual adjustment (positive or negative), always audited. */
    public function adjust(User $user, string $amount, string $reason, User $actor): WalletTransaction
    {
        $amount = Money::normalize($amount);
        if (Money::compare($amount, '0') === 0) {
            throw ServiceException::make('invalid_amount', 'The adjustment cannot be zero.', 'amount');
        }
        $tx = $this->apply($user, $amount, 'adjustment', $reason, 'admin', null, null, ['created_by' => $actor->id]);
        $this->audit->log('wallet.adjusted', $user, ['amount' => $amount, 'reason' => $reason, 'transaction' => $tx->public_id], $actor);

        return $tx;
    }

    public function assertCanAfford(User $user, string $amount): void
    {
        if (Money::compare($this->balance($user), Money::normalize($amount)) < 0) {
            throw ServiceException::make('insufficient_balance', 'Your balance of BDT '.$this->balance($user).' is not enough. Please add credit (BDT '.Money::normalize($amount).' needed).', 'balance', 402);
        }
    }

    /** Creates a pending top-up order to be paid through a payment gateway (bKash). */
    public function createTopupOrder(User $user, string $amount): Order
    {
        $amount = Money::normalize($amount);
        if (Money::compare($amount, self::MIN_TOPUP) < 0 || Money::compare($amount, self::MAX_TOPUP) > 0) {
            throw ServiceException::make('invalid_amount', 'Enter an amount between BDT '.self::MIN_TOPUP.' and BDT '.self::MAX_TOPUP.'.', 'amount');
        }
        $order = Order::create([
            'reference' => 'ORD'.now()->format('ymd').Str::upper(Str::random(8)),
            'user_id' => $user->id, 'tenant_id' => $user->tenant_id, 'plan_id' => null, 'kind' => 'wallet_topup', 'interval' => null,
            'subtotal' => $amount, 'discount' => '0.00', 'tax' => '0.00', 'total' => $amount,
            'currency' => config('platform.billing.currency'), 'price_snapshot' => ['topup' => $amount], 'status' => 'pending',
            'expires_at' => now()->addMinutes(config('platform.billing.order_ttl_minutes')),
        ]);
        $this->audit->log('wallet.topup_started', $order, ['amount' => $amount], $user);

        return $order;
    }

    private function apply(User $user, string $signedAmount, string $type, string $description, string $service, ?Model $reference, ?string $key, array $extra): WalletTransaction
    {
        return DB::transaction(function () use ($user, $signedAmount, $type, $description, $service, $reference, $key, $extra) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($key && ($existing = WalletTransaction::where('idempotency_key', $key)->first())) {
                return $existing; // already applied
            }
            $new = Money::add((string) $locked->balance, $signedAmount);
            if (Money::compare($new, '0') < 0) {
                throw ServiceException::make('insufficient_balance', 'Your balance of BDT '.Money::normalize((string) $locked->balance).' is not enough. Please add credit (BDT '.Money::sub('0', $signedAmount).' needed).', 'balance', 402);
            }
            $locked->forceFill(['balance' => $new])->save();
            $user->setAttribute('balance', $new);

            return WalletTransaction::create([
                'user_id' => $locked->id, 'type' => $type, 'amount' => $signedAmount, 'balance_after' => $new, 'status' => 'completed',
                'description' => Str::limit($description, 250, ''), 'service' => $service,
                'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(),
                'idempotency_key' => $key,
            ] + array_intersect_key($extra, array_flip(['order_id', 'payment_id', 'created_by', 'meta'])));
        });
    }
}
