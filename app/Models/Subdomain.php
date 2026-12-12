<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subdomain extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId, SoftDeletes;

    /** Statuses that count against quota. */
    public const COUNTED_STATUSES = ['pending', 'active', 'failed', 'suspended', 'read_only'];

    protected $fillable = [
        'domain_id', 'user_id', 'tenant_id', 'label', 'fqdn', 'record_type', 'target', 'proxied', 'ttl', 'status',
        'cloudflare_record_id', 'idempotency_key', 'last_verified_at', 'last_verification_result', 'last_error',
        'provision_attempts', 'expires_at', 'purchased_at', 'auto_renew', 'price_paid', 'nameserver_mode', 'nameservers',
        'ns_record_ids', 'renewed_at', 'note',
    ];

    protected $hidden = ['id', 'domain_id', 'user_id', 'tenant_id', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'proxied' => 'boolean', 'last_verified_at' => 'datetime', 'expires_at' => 'datetime', 'purchased_at' => 'datetime',
            'renewed_at' => 'datetime', 'auto_renew' => 'boolean', 'price_paid' => 'decimal:2', 'nameservers' => 'array', 'ns_record_ids' => 'array',
        ];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class)->withTrashed();
    }

    public function dnsRecords(): HasMany
    {
        return $this->hasMany(DnsRecord::class);
    }

    public function isWritable(): bool
    {
        return in_array($this->status, ['active', 'failed', 'pending'], true);
    }
}
