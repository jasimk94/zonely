<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TempInboxResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'address' => $this->address,
            'status' => $this->isLive() ? 'active' : ($this->status === 'active' ? 'expired' : $this->status),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'receive_only' => true,
            'message_count' => $this->whenCounted('messages'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
