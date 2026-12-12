<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CloudflareZone extends Model
{
    protected $fillable = ['cloudflare_connection_id', 'zone_id', 'name', 'status', 'name_servers', 'original_name_servers', 'last_synced_at'];

    protected function casts(): array
    {
        return ['name_servers' => 'array', 'original_name_servers' => 'array', 'last_synced_at' => 'datetime'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(CloudflareConnection::class, 'cloudflare_connection_id');
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
