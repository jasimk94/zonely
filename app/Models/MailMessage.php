<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailMessage extends Model
{
    use HasPublicId;

    public const FOLDERS = ['inbox', 'sent', 'drafts', 'spam', 'trash', 'archive'];

    protected $fillable = [
        'mailbox_id', 'folder', 'previous_folder', 'message_id', 'in_reply_to', 'thread_key', 'from_address', 'from_name', 'to', 'cc', 'bcc',
        'reply_to', 'subject', 'body_text', 'body_html', 'snippet', 'is_read', 'is_starred', 'is_important', 'has_attachments',
        'size_bytes', 'delivery_status', 'delivery_error', 'sent_at', 'received_at',
    ];

    protected $hidden = ['id', 'mailbox_id'];

    protected function casts(): array
    {
        return [
            'to' => 'array', 'cc' => 'array', 'bcc' => 'array', 'is_read' => 'boolean', 'is_starred' => 'boolean',
            'is_important' => 'boolean', 'has_attachments' => 'boolean', 'sent_at' => 'datetime', 'received_at' => 'datetime',
        ];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MailAttachment::class);
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(MailLabel::class, 'mail_label_message');
    }

    public function date(): ?\Illuminate\Support\Carbon
    {
        return $this->received_at ?? $this->sent_at ?? $this->created_at;
    }

    /** Display name of the "other party" for the list view. */
    public function counterpart(): string
    {
        if (in_array($this->folder, ['sent', 'drafts'], true)) {
            $to = collect($this->to ?? [])->pluck('address')->filter()->implode(', ');

            return $to !== '' ? 'To: '.$to : '(no recipients)';
        }

        return $this->from_name ?: $this->from_address;
    }

    public static function addressLine(?array $list): string
    {
        return collect($list ?? [])->map(fn ($a) => ! empty($a['name']) ? "{$a['name']} <{$a['address']}>" : $a['address'])->implode(', ');
    }
}
