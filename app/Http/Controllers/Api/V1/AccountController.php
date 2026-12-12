<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Services\Plans\EntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $u = $request->user();

        return ApiResponse::ok([
            'id' => $u->public_id, 'name' => $u->name, 'email' => $u->email, 'email_verified' => (bool) $u->email_verified_at,
            'role' => $u->role, 'two_factor_enabled' => (bool) $u->two_factor_confirmed_at, 'created_at' => $u->created_at->toIso8601String(),
        ]);
    }

    public function overview(Request $request, EntitlementService $entitlements): JsonResponse
    {
        $u = $request->user();
        $sub = $entitlements->subscription($u);

        return ApiResponse::ok([
            'subscription' => $sub ? new SubscriptionResource($sub) : null,
            'usage' => $entitlements->summary($u),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        return ApiResponse::ok($request->user()->notifications()->latest()->paginate(20)->through(fn ($n) => [
            'id' => $n->id, 'title' => $n->data['title'] ?? '', 'body' => $n->data['body'] ?? '', 'key' => $n->data['key'] ?? null,
            'read' => (bool) $n->read_at, 'created_at' => $n->created_at->toIso8601String(),
        ]));
    }
}
