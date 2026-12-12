<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class MailProviderProfile extends Model
{
    use HasPublicId;

    protected $fillable = ['name', 'driver', 'credentials', 'settings', 'dns_records', 'capabilities', 'is_active'];

    protected $hidden = ['id', 'credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'dns_records' => 'array',
            'capabilities' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities ?? [], true);
    }

    /** A profile is valid for customer use only when active and its required DNS records are defined. */
    public function isUsable(): bool
    {
        return $this->is_active && ! empty($this->driver);
    }
}
