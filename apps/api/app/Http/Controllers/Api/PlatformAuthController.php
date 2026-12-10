<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\PlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Platform Console authentication (BE-022, DEC-040; docs/PLATFORM_CONTRACT.md).
 * A dedicated realm: credentials are checked against the platform_users
 * table and the issued token carries the single `platform` ability with
 * no agency/membership binding. The `platform` guard's provider check
 * keeps this surface and the internal/Portal surfaces mutually
 * unreachable (401 both ways). Inside the realm, the account's role
 * decides its permissions (config/platform_rbac.php).
 */
class PlatformAuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = PlatformUser::where('email', $request->input('email'))->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            throw new ApiException('INVALID_CREDENTIALS', 401);
        }
        if (! $user->is_active) {
            throw new ApiException('ACCOUNT_DISABLED', 403);
        }

        $token = $user->createToken('platform', ['platform'])->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'platform_user' => $this->userPayload($user),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userPayload($request->user())]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            throw new ApiException('CURRENT_PASSWORD_MISMATCH', 422);
        }

        $user->forceFill(['password' => Hash::make($request->new_password)])->save();

        // Same convention as the internal change-password: revoke
        // every other session; the current token stays valid.
        $currentId = $user->currentAccessToken()->id;
        $user->tokens()->where('id', '!=', $currentId)->delete();

        return response()->json(['data' => ['changed' => true]]);
    }

    /**
     * Session payload for the console shell: identity plus the role and
     * effective permission codes, so the FE renders exactly the spaces
     * this account may enter (DEC-040). The API still enforces every
     * permission per route; this list only drives navigation.
     */
    private function userPayload(PlatformUser $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'permissions' => $user->permissions(),
        ];
    }
}
