<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Plans\EntitlementService;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

class AuthController extends Controller
{
    /** Issue a Sanctum token for mobile/API clients. Honors 2FA and plan API access. */
    public function token(Request $request, EntitlementService $entitlements): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'required|string|max:100',
            'otp' => 'nullable|string|max:20',
        ]);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }
        if ($user->status !== 'active') {
            return ApiResponse::error('account_suspended', 'Your account is suspended.', 403);
        }
        if ($user->two_factor_confirmed_at) {
            $valid = $data['otp'] && app(TwoFactorAuthenticationProvider::class)->verify(decrypt($user->two_factor_secret), $data['otp']);
            if (! $valid) {
                return ApiResponse::error('two_factor_required', 'A valid two-factor code is required.', 401);
            }
        }
        if (! $user->isStaff() && ! $entitlements->allows($user, 'api.access')) {
            return ApiResponse::error('plan_not_permitted', 'Your plan does not include API access.', 403);
        }

        $token = $user->createToken($data['device_name'], ['*'], now()->addDays(90));

        return ApiResponse::ok(['token' => $token->plainTextToken, 'token_type' => 'Bearer', 'expires_at' => $token->accessToken->expires_at?->toIso8601String()], 201);
    }

    public function register(Request $request, CreateNewUser $creator): JsonResponse
    {
        $user = $creator->create($request->all());
        event(new Registered($user));

        return ApiResponse::ok(['id' => $user->public_id, 'email' => $user->email, 'email_verification_required' => true], 201);
    }

    public function revoke(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::ok(['revoked' => true]);
    }
}
