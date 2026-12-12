<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TempInbox extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $fillable = ['mail_domain_id', 'user_id', 'tenant_id', 'session_id', 'address', 'access_token', 'created_ip', 'status', 'expires_at'];

    protected $hidden = ['id', 'mail_domain_id', 'user_id', 'tenant_id', 'session_id', 'access_token', 'created_ip'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function mailDomain(): BelongsTo
    {
        return $this->belongsTo(MailDomain::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class)->latest('received_at');
    }

    public function isLive(): bool
    {
        return $this->status === 'active' && $this->expires_at->isFuture();
    }
}
