<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailDomain extends Model
{
    protected $fillable = [
        'domain_id', 'mail_provider_profile_id', 'provider_domain_id', 'status', 'mx_status', 'spf_status',
        'dkim_status', 'dmarc_status', 'dns_checked_at', 'last_error', 'routing_status', 'routing_error', 'routing_checked_at',
    ];

    protected function casts(): array
    {
        return ['dns_checked_at' => 'datetime', 'routing_checked_at' => 'datetime'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class)->withTrashed();
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(MailProviderProfile::class, 'mail_provider_profile_id');
    }

    public function mailboxes(): HasMany
    {
        return $this->hasMany(Mailbox::class);
    }

    public function tempInboxes(): HasMany
    {
        return $this->hasMany(TempInbox::class);
    }

    public function dnsRecords(): HasMany
    {
        return $this->hasMany(DnsRecord::class);
    }
}
