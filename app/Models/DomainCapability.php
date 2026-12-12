<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DomainCapability extends Model
{
    public const OFF_POLICIES = ['keep_active', 'read_only', 'suspend', 'migrate'];

    protected $fillable = [
        'domain_id', 'subdomain_enabled', 'mail_enabled', 'temp_mail_enabled', 'mailbox_enabled', 'forwarding_enabled',
        'subdomain_off_policy', 'mail_off_policy', 'domain_price_yearly', 'mailbox_price_yearly',
    ];

    protected $attributes = [
        'subdomain_enabled' => false,
        'mail_enabled' => false,
        'temp_mail_enabled' => false,
        'mailbox_enabled' => false,
        'forwarding_enabled' => false,
        'subdomain_off_policy' => 'keep_active',
        'mail_off_policy' => 'keep_active',
    ];

    protected function casts(): array
    {
        return [
            'subdomain_enabled' => 'boolean',
            'mail_enabled' => 'boolean',
            'temp_mail_enabled' => 'boolean',
            'mailbox_enabled' => 'boolean',
            'forwarding_enabled' => 'boolean',
            'domain_price_yearly' => 'decimal:2',
            'mailbox_price_yearly' => 'decimal:2',
        ];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
