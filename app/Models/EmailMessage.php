<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailMessage extends Model
{
    use HasPublicId;

    protected $fillable = [
        'temp_inbox_id', 'mailbox_id', 'message_id', 'from_address', 'from_name', 'to_address', 'subject', 'body_text',
        'body_html', 'size_bytes', 'storage_path', 'headers', 'has_attachments', 'is_read', 'spam_verdict', 'received_at', 'expires_at',
    ];

    protected $hidden = ['id', 'temp_inbox_id', 'mailbox_id', 'storage_path', 'headers'];

    protected function casts(): array
    {
        return ['headers' => 'array', 'has_attachments' => 'boolean', 'is_read' => 'boolean', 'received_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function tempInbox(): BelongsTo
    {
        return $this->belongsTo(TempInbox::class);
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }
}
