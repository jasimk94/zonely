<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CloudflareConnection extends Model
{
    use HasPublicId;

    protected $fillable = ['tenant_id', 'user_id', 'name', 'type', 'auth_type', 'account_id', 'api_token', 'status', 'last_verified_at', 'last_error', 'settings'];

    /** The token is never serialized to the browser or API. */
    protected $hidden = ['id', 'api_token'];

    protected function casts(): array
    {
        return ['api_token' => 'encrypted', 'last_verified_at' => 'datetime', 'settings' => 'array'];
    }

    public function zones(): HasMany
    {
        return $this->hasMany(CloudflareZone::class);
    }
}
