<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\SuperAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * System Admin authentication (BE-016, docs/SYSTEM_ADMIN_CONTRACT.md
 * D1). A dedicated surface: credentials are checked against the
 * super_admins table and the issued token carries the single
 * `super_admin` ability with no agency/membership binding. The
 * `super_admin` guard's provider check keeps this surface and the
 * internal/Portal surfaces mutually unreachable (401 both ways).
 */
class SuperAdminAuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $admin = SuperAdmin::where('email', $request->input('email'))->first();

        if (! $admin || ! Hash::check($request->input('password'), $admin->password)) {
            throw new ApiException('INVALID_CREDENTIALS', 401);
        }

        $token = $admin->createToken('super-admin', ['super_admin'])->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'super_admin' => $this->adminPayload($admin),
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
        return response()->json(['data' => $this->adminPayload($request->user())]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $admin = $request->user();

        if (! Hash::check($request->current_password, $admin->password)) {
            throw new ApiException('CURRENT_PASSWORD_MISMATCH', 422);
        }

        $admin->forceFill(['password' => Hash::make($request->new_password)])->save();

        // Same convention as the internal change-password: revoke
        // every other session; the current token stays valid.
        $currentId = $admin->currentAccessToken()->id;
        $admin->tokens()->where('id', '!=', $currentId)->delete();

        return response()->json(['data' => ['changed' => true]]);
    }

    private function adminPayload(SuperAdmin $admin): array
    {
        return [
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email,
        ];
    }
}
