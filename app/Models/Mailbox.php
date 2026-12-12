<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Mailbox extends Model
{
    use BelongsToTenant, HasFactory, HasPublicId, SoftDeletes;

    public const COUNTED_STATUSES = ['pending', 'active', 'failed', 'suspended', 'read_only'];

    protected $fillable = [
        'mail_domain_id', 'user_id', 'tenant_id', 'type', 'local_part', 'address', 'forward_to', 'provider_mailbox_id',
        'quota_mb', 'used_mb', 'status', 'last_error', 'expires_at', 'usage_synced_at',
    ];

    protected $hidden = ['id', 'mail_domain_id', 'user_id', 'tenant_id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'usage_synced_at' => 'datetime'];
    }

    public function mailDomain(): BelongsTo
    {
        return $this->belongsTo(MailDomain::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function usagePercent(): int
    {
        return $this->quota_mb > 0 ? (int) min(100, round($this->used_mb / $this->quota_mb * 100)) : 0;
    }
}
