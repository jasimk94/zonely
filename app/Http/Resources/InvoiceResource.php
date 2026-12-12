<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'number' => $this->number,
            'type' => $this->type,
            'status' => $this->status,
            'subtotal' => (string) $this->subtotal,
            'discount' => (string) $this->discount,
            'tax' => (string) $this->tax,
            'total' => (string) $this->total,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'gateway_reference' => $this->gateway_reference,
            'issued_at' => $this->issued_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'description' => $i->description, 'quantity' => $i->quantity, 'unit_price' => (string) $i->unit_price,
                'amount' => (string) $i->amount, 'period_start' => $i->period_start?->toDateString(), 'period_end' => $i->period_end?->toDateString(),
            ])),
            'pdf_url' => route('api.v1.invoices.pdf', $this->public_id),
        ];
    }
}
