<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Domain extends Model
{
    use HasFactory, HasPublicId, SoftDeletes;

    public const STATUSES = ['active', 'paused', 'pending', 'failed', 'archived'];

    protected $fillable = [
        'name', 'unicode_name', 'ownership', 'tenant_id', 'owner_user_id', 'cloudflare_zone_id', 'verification_status',
        'verified_at', 'dns_mode', 'dns_status', 'status', 'customer_creation_enabled', 'max_subdomains', 'max_mailboxes',
        'per_user_subdomain_limit', 'per_user_mailbox_limit', 'per_tenant_subdomain_limit', 'per_tenant_mailbox_limit',
        'reserved_labels', 'subdomain_record_type', 'subdomain_default_target', 'subdomain_proxied', 'subdomain_ttl',
        'allow_custom_target', 'mail_provider_profile_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'customer_creation_enabled' => 'boolean',
            'reserved_labels' => 'array',
            'subdomain_proxied' => 'boolean',
            'allow_custom_target' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Every domain gets a capability row; both services default to OFF (never auto-enabled).
        static::created(function (Domain $domain) {
            $domain->capabilities()->firstOrCreate([]);
        });
    }

    public function capabilities(): HasOne
    {
        return $this->hasOne(DomainCapability::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(CloudflareZone::class, 'cloudflare_zone_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function mailProviderProfile(): BelongsTo
    {
        return $this->belongsTo(MailProviderProfile::class);
    }

    public function mailDomain(): HasOne
    {
        return $this->hasOne(MailDomain::class);
    }

    public function parentDomain(): HasOne
    {
        return $this->hasOne(ParentDomain::class);
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'domain_plan_rules')
            ->withPivot(['max_subdomains_per_user', 'max_mailboxes_per_user'])->withTimestamps();
    }

    public function subdomains(): HasMany
    {
        return $this->hasMany(Subdomain::class);
    }

    public function dnsRecords(): HasMany
    {
        return $this->hasMany(DnsRecord::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(DomainVerification::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified';
    }

    public function subdomainEnabled(): bool
    {
        return (bool) $this->capabilities?->subdomain_enabled;
    }

    public function mailEnabled(): bool
    {
        return (bool) $this->capabilities?->mail_enabled;
    }

    public function displayName(): string
    {
        return $this->unicode_name ?: $this->name;
    }
}
