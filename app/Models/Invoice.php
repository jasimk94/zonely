<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Invoice extends Model
{
    use BelongsToTenant, HasPublicId;

    /** Fields that may still change after issue (status lifecycle only). Everything else is an immutable snapshot. */
    public const MUTABLE_AFTER_ISSUE = ['status', 'paid_at', 'payment_id', 'payment_method', 'gateway_reference', 'pdf_path', 'updated_at'];

    protected $fillable = [
        'number', 'user_id', 'tenant_id', 'order_id', 'payment_id', 'seller_snapshot', 'customer_snapshot', 'subtotal',
        'discount', 'tax', 'total', 'currency', 'payment_method', 'gateway_reference', 'status', 'type',
        'credit_for_invoice_id', 'issued_at', 'due_at', 'paid_at', 'pdf_path',
    ];

    protected function casts(): array
    {
        return [
            'seller_snapshot' => 'array', 'customer_snapshot' => 'array', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2',
            'tax' => 'decimal:2', 'total' => 'decimal:2', 'issued_at' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice) {
            $changed = array_diff(array_keys($invoice->getDirty()), self::MUTABLE_AFTER_ISSUE);
            if ($changed !== []) {
                throw new LogicException('Issued invoices are immutable: '.implode(', ', $changed));
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
