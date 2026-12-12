<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailAttachment extends Model
{
    use HasPublicId;

    protected $fillable = ['mail_message_id', 'filename', 'mime_type', 'size_bytes', 'disk', 'path'];

    protected $hidden = ['id', 'mail_message_id', 'disk', 'path'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(MailMessage::class, 'mail_message_id');
    }
}
