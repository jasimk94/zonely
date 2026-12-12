<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerBranding extends Model
{
    protected $table = 'reseller_branding';

    protected $fillable = [
        'tenant_id', 'brand_name', 'logo_path', 'favicon_path', 'primary_color', 'accent_color',
        'portal_domain', 'portal_domain_status', 'portal_verification_token', 'portal_verified_at',
        'support_email', 'support_url',
    ];

    protected function casts(): array
    {
        return ['portal_verified_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
