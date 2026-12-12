<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_free' => $this->is_free,
            'price_monthly' => (string) $this->price_monthly,
            'price_yearly' => (string) $this->price_yearly,
            'currency' => $this->currency,
            'trial_days' => $this->trial_days,
            'features' => $this->features->mapWithKeys(fn ($f) => [$f->key => $f->value]),
        ];
    }
}
