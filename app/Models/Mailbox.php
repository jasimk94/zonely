<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Mailbox extends Model implements AuthenticatableContract
{
    use Authenticatable;

    use BelongsToTenant, HasFactory, HasPublicId, SoftDeletes;

    public const COUNTED_STATUSES = ['pending', 'active', 'failed', 'suspended', 'read_only'];

    protected $fillable = [
        'mail_domain_id', 'user_id', 'tenant_id', 'type', 'local_part', 'address', 'forward_to', 'provider_mailbox_id',
        'quota_mb', 'used_mb', 'status', 'last_error', 'expires_at', 'usage_synced_at',
        'password', 'display_name', 'signature', 'settings', 'purchased_at', 'auto_renew', 'price_paid', 'last_login_at',
    ];

    protected $hidden = ['id', 'mail_domain_id', 'user_id', 'tenant_id', 'password'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime', 'usage_synced_at' => 'datetime', 'purchased_at' => 'datetime', 'last_login_at' => 'datetime',
            'password' => 'hashed', 'settings' => 'array', 'auto_renew' => 'boolean', 'price_paid' => 'decimal:2',
        ];
    }

    public function mailDomain(): BelongsTo
    {
        return $this->belongsTo(MailDomain::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function mailMessages(): HasMany
    {
        return $this->hasMany(MailMessage::class);
    }

    public function labels(): HasMany
    {
        return $this->hasMany(MailLabel::class);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    public function fromName(): string
    {
        return $this->display_name ?: $this->local_part;
    }

    /** No "remember me" column on mailboxes. */
    public function getRememberTokenName()
    {
        return '';
    }

    public function canSignIn(): bool
    {
        return $this->type === 'mailbox' && $this->status === 'active' && $this->password !== null;
    }

    public function usagePercent(): int
    {
        return $this->quota_mb > 0 ? (int) min(100, round($this->used_mb / $this->quota_mb * 100)) : 0;
    }
}
