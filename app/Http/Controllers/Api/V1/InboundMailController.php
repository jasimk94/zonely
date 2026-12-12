<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MailProviderProfile;
use App\Services\TemporaryMail\InboundMailService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives messages for temporary inboxes from the inbound processor.
 * Headers: X-Zonely-Timestamp, X-Zonely-Signature = hex(hmac_sha256(timestamp + "." + body, inbound_secret)).
 */
class InboundMailController extends Controller
{
    public function __invoke(Request $request, string $profile, InboundMailService $inbound): JsonResponse
    {
        $profileModel = MailProviderProfile::where('public_id', $profile)->where('is_active', true)->first();
        if (! $profileModel || ! $inbound->verifySignature($profileModel, $request->getContent(), $request->header('X-Zonely-Signature'), $request->header('X-Zonely-Timestamp'))) {
            return ApiResponse::error('invalid_signature', 'Invalid signature.', 401);
        }
        $data = $request->validate([
            'recipient' => 'required|string|max:254',
            'from' => 'required|string|max:254',
            'from_name' => 'nullable|string|max:254',
            'subject' => 'nullable|string|max:1000',
            'text' => 'nullable|string',
            'html' => 'nullable|string',
            'message_id' => 'nullable|string|max:500',
            'size' => 'nullable|integer|min:0',
            'attachments_count' => 'nullable|integer|min:0',
            'headers' => 'nullable|array',
            'spam_verdict' => 'nullable|string|max:20',
            'in_reply_to' => 'nullable|string|max:500',
            'to' => 'nullable|array|max:100',
            'to.*' => 'string|max:254',
            'cc' => 'nullable|array|max:100',
            'cc.*' => 'string|max:254',
            'attachments' => 'nullable|array|max:25',
            'attachments.*.filename' => 'required_with:attachments|string|max:255',
            'attachments.*.content_type' => 'nullable|string|max:120',
            'attachments.*.content_base64' => 'required_with:attachments|string',
        ]);
        $result = $inbound->accept($profileModel, $data);

        // Always 202 for unknown recipients so addresses cannot be enumerated.
        return ApiResponse::ok(['result' => $result === 'dropped' ? 'accepted' : $result], 202);
    }
}
