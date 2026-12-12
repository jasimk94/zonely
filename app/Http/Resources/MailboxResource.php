<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MailboxResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'address' => $this->address,
            'type' => $this->type,
            'forward_to' => $this->forward_to,
            'status' => $this->status,
            'quota_mb' => $this->quota_mb,
            'used_mb' => $this->used_mb,
            'last_error' => $this->last_error,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
