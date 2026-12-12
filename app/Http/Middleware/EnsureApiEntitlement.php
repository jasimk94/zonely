<?php

namespace App\Http\Middleware;

use App\Services\Plans\EntitlementService;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API access is a plan feature (spec §15/§17). It is re-checked on every request,
 * so a token issued on a paid plan stops working after a downgrade or suspension.
 */
class EnsureApiEntitlement
{
    public function __construct(private EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->isStaff() && ! $this->entitlements->allows($user, 'api.access')) {
            return ApiResponse::error('plan_required', 'Your current plan does not include API access.', 403);
        }

        return $next($request);
    }
}
