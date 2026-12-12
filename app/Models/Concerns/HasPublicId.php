<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Exposes a ULID public identifier instead of sequential primary keys (IDOR hardening).
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function ($model) {
            if (empty($model->public_id)) {
                $model->public_id = (string) Str::ulid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
