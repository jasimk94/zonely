<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatConversation extends Model
{
    use HasPublicId;

    protected $fillable = ['user_id', 'guest_token', 'name', 'email', 'status', 'assigned_to', 'ip_address', 'last_message_at', 'agent_read_at', 'visitor_read_at'];

    protected $hidden = ['id', 'user_id', 'guest_token', 'assigned_to', 'ip_address'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'agent_read_at' => 'datetime', 'visitor_read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function displayName(): string
    {
        return $this->user?->name ?? $this->name ?? 'Visitor';
    }

    public function unreadForAgent(): bool
    {
        return $this->last_message_at && (! $this->agent_read_at || $this->agent_read_at->lt($this->last_message_at))
            && $this->messages()->where('sender', 'visitor')->where('created_at', '>', $this->agent_read_at ?? '1970-01-01')->exists();
    }
}
