<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DomainVerification extends Model
{
    protected $fillable = ['domain_id', 'method', 'record_name', 'token', 'status', 'expires_at', 'last_checked_at', 'verified_at', 'last_result'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'last_checked_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
