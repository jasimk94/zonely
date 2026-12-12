<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A domain as shown in a customer picker. Only the service-relevant fields are exposed. */
class DomainOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_filter([
            'id' => $this->public_id,
            'name' => $this->name,
            'display_name' => $this->displayName(),
            'ownership' => $this->ownership,
            'custom_target_allowed' => $this->when(isset($this->allow_custom_target), (bool) $this->allow_custom_target),
            'mail_products' => $this->resource->mail_products ?? null,
        ], fn ($v) => $v !== null);
    }
}
