<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    protected $fillable = ['invoice_id', 'description', 'billing_interval', 'period_start', 'period_end', 'quantity', 'unit_price', 'amount'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2'];
    }
}
