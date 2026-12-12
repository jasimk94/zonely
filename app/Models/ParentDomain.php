<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentDomain extends Model
{
    protected $fillable = ['domain_id', 'tagline', 'featured', 'sort_order'];

    protected function casts(): array
    {
        return ['featured' => 'boolean'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
