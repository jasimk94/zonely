<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DnsRecord extends Model
{
    public const MAIL_PURPOSES = ['mail_mx', 'mail_spf', 'mail_dkim', 'mail_dmarc', 'mail_verification', 'mail_other'];

    protected $fillable = [
        'cloudflare_zone_id', 'domain_id', 'subdomain_id', 'mail_domain_id', 'created_by', 'provider_record_id', 'type',
        'name', 'content', 'ttl', 'proxied', 'priority', 'purpose', 'is_critical', 'status', 'last_error',
    ];

    protected function casts(): array
    {
        return ['proxied' => 'boolean', 'is_critical' => 'boolean'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(Subdomain::class);
    }

    public function isMailRecord(): bool
    {
        return in_array($this->purpose, self::MAIL_PURPOSES, true);
    }
}
