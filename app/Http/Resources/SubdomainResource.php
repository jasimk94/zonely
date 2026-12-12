<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubdomainResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'fqdn' => $this->fqdn,
            'label' => $this->label,
            'parent_domain' => $this->domain?->name,
            'record_type' => $this->record_type,
            'target' => $this->target,
            'proxied' => $this->proxied,
            'ttl' => $this->ttl,
            'status' => $this->status,
            'last_error' => $this->last_error,
            'last_verified_at' => $this->last_verified_at?->toIso8601String(),
            'verification' => $this->last_verification_result,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
