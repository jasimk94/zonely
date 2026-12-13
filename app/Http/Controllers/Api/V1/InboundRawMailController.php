<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MailProviderProfile;
use App\Services\Mail\RawInboundMail;
use App\Services\TemporaryMail\InboundMailService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Raw RFC 5322 message from an email router (e.g. the Cloudflare Email Worker in deploy/).
 * Body: the raw message. Headers: X-Zonely-Recipient (envelope recipient),
 * X-Zonely-Timestamp, X-Zonely-Signature = hex(hmac_sha256(timestamp + "." + body, inbound_secret)).
 */
class InboundRawMailController extends Controller
{
    public function __invoke(Request $request, string $profile, InboundMailService $inbound, RawInboundMail $raw): JsonResponse
    {
        $p = MailProviderProfile::where('public_id', $profile)->where('is_active', true)->first();
        $body = $request->getContent();
        if (! $p || ! $inbound->verifySignature($p, $body, $request->header('X-Zonely-Signature'), $request->header('X-Zonely-Timestamp'))) {
            return ApiResponse::error('invalid_signature', 'Invalid signature.', 401);
        }
        if (strlen($body) > 30 * 1024 * 1024) {
            return ApiResponse::error('too_large', 'Message too large.', 413);
        }
        $rcpt = array_filter(array_map('trim', explode(',', (string) $request->header('X-Zonely-Recipient'))));
        $result = $raw->deliver($body, $rcpt, $p);

        return ApiResponse::ok(['result' => 'accepted'] + $result, 202); // never reveal which addresses exist
    }
}
