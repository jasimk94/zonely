<?php

namespace App\Http\Resources;

use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmailMessageResource extends JsonResource
{
    public bool $full = false;

    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->public_id,
            'from' => $this->from_address,
            'from_name' => $this->from_name,
            'subject' => $this->subject,
            'preview' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $this->body_text)), 0, 140),
            'has_attachments' => $this->has_attachments,
            'is_read' => $this->is_read,
            'received_at' => $this->received_at?->toIso8601String(),
        ];
        if ($this->full) {
            $data['text'] = $this->body_text;
            $data['html'] = HtmlSanitizer::clean($this->body_html);
        }

        return $data;
    }
}
