<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory, HasPublicId;

    protected $fillable = [
        'tenant_id', 'name', 'slug', 'description', 'is_free', 'is_default', 'price_monthly', 'price_yearly',
        'currency', 'trial_days', 'sort_order', 'is_active', 'is_public',
    ];

    protected function casts(): array
    {
        return [
            'is_free' => 'boolean', 'is_default' => 'boolean', 'is_active' => 'boolean', 'is_public' => 'boolean',
            'price_monthly' => 'decimal:2', 'price_yearly' => 'decimal:2',
        ];
    }

    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class);
    }

    public function feature(string $key, mixed $default = null): mixed
    {
        $feature = $this->relationLoaded('features')
            ? $this->features->firstWhere('key', $key)
            : $this->features()->where('key', $key)->first();

        return $feature ? $feature->value : $default;
    }

    public function priceFor(string $interval): string
    {
        return match ($interval) {
            'yearly' => (string) $this->price_yearly,
            'monthly' => (string) $this->price_monthly,
            default => '0.00',
        };
    }
}
