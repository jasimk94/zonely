<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = ['name', 'slug', 'status', 'white_label_enabled', 'markup_percent', 'support_email'];

    protected function casts(): array
    {
        return ['white_label_enabled' => 'boolean', 'markup_percent' => 'decimal:2'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_users')->withPivot('role')->withTimestamps();
    }

    public function branding(): HasOne
    {
        return $this->hasOne(ResellerBranding::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
