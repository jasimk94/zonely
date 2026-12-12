<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MailLabel extends Model
{
    use HasPublicId;

    public const COLORS = ['slate', 'red', 'amber', 'emerald', 'sky', 'violet', 'pink'];

    protected $fillable = ['mailbox_id', 'name', 'color'];

    protected $hidden = ['id', 'mailbox_id'];

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function messages(): BelongsToMany
    {
        return $this->belongsToMany(MailMessage::class, 'mail_label_message');
    }
}
