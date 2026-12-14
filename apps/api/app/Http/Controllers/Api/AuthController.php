<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\Concerns\HandlesPasswordReset;
use App\Http\Controllers\Api\Concerns\IssuesMembershipTokens;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\UploadAvatarRequest;
use App\Models\Membership;
use App\Models\User;
use App\Support\Tenant;
use App\Support\UserAvatarStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Hash;

/**
 * Internal authentication (DEC-018; docs/AUTH_CONTRACT.md). One
 * identity, many memberships: login lands on the single/remembered
 * staff membership or returns a selection token + membership list.
 * Full tokens carry the `app` ability and are bound to a membership.
 */
class AuthController extends Controller
{
    use HandlesPasswordReset, IssuesMembershipTokens;

    protected function passwordBroker(): string
    {
        return 'users';
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authenticateIdentity($request);

        $data = $this->loginOutcome(
            $user,
            Membership::KIND_STAFF,
            fn (User $u, Membership $m, string $token) => $this->sessionPayload($u, $m, $token),
            $this->identityPayload($user),
        );

        return response()->json(['data' => $data]);
    }

    public function selectAgency(Request $request): JsonResponse
    {
        $data = $this->selectMembership(
            $request,
            Membership::KIND_STAFF,
            fn (User $u, Membership $m, string $token) => $this->sessionPayload($u, $m, $token),
        );

        return response()->json(['data' => $data]);
    }

    public function switchAgency(Request $request): JsonResponse
    {
        $data = $this->selectMembership(
            $request,
            null,
            fn (User $u, Membership $m, string $token) => $this->sessionPayload($u, $m, $token),
        );

        return response()->json(['data' => $data]);
    }

    public function memberships(Request $request): JsonResponse
    {
        $memberships = $this->activeMemberships($request->user());

        return response()->json([
            'data' => $memberships->map(fn (Membership $m) => $this->membershipPayload($m))->all(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $membership = Tenant::membership();

        return response()->json([
            'data' => [
                'user' => $this->identityPayload($user, $membership),
                'agency' => $this->agencyPayload($membership),
                'membership' => $this->membershipPayload($membership),
                'memberships' => $this->activeMemberships($user)
                    ->map(fn (Membership $m) => $this->membershipPayload($m))->all(),
            ],
        ]);
    }

    /**
     * Identity-level profile update (BE-013, DEC-031; extended by
     * BE-018, DEC-035). Locale and name belong to the identity, not
     * to any membership, so the route sits outside the tenant
     * middleware: it works through whichever membership the token is
     * bound to, and the stored locale then drives SetApiLocale on
     * every later request. BE-018 adds `name` (identity, D1) plus
     * `job_title` / `phone`, which land on the membership the token
     * is bound to — and only that membership (D1). The response is
     * the identity payload plus the bound membership's payload (D2)
     * so the FE can refresh its session state without a second call.
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $identity = [];
        if (array_key_exists('locale', $data)) {
            $identity['locale'] = $data['locale'];
        }
        if (array_key_exists('name', $data)) {
            $identity['name'] = $data['name'];
        }
        if ($identity !== []) {
            $user->forceFill($identity)->save();
        }

        $membership = $this->tokenBoundMembership($request);
        if ($membership && (array_key_exists('job_title', $data) || array_key_exists('phone', $data))) {
            $membership->forceFill(array_intersect_key($data, array_flip(['job_title', 'phone'])))->save();
            $membership->load(['agency', 'client', 'roles']);
        }

        // FIX-062 (QA-012 finding 2, staff mirror): build the
        // identity payload WITH the bound membership, like login
        // and /me — without it `roles` / `permissions` came back
        // empty on this response only.
        $payload = $this->identityPayload($user, $membership);
        if ($membership) {
            $payload['membership'] = $this->membershipPayload($membership);
        }

        return response()->json(['data' => $payload]);
    }


    /**
     * FE-053: the identity's profile picture (same store/discipline
     * as the Portal surface, FE-052). Identity-level — outside the
     * tenant middleware, only ever the caller's own avatar; upload
     * replaces, delete is idempotent, the stream 404s when none.
     */
    public function uploadAvatar(UploadAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        UserAvatarStore::store($request->file('file'), $user);

        return response()->json(['data' => ['avatar' => $this->avatarPayload($user)]]);
    }

    public function destroyAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        UserAvatarStore::delete($user);

        return response()->json(['data' => ['avatar' => $this->avatarPayload($user)]]);
    }

    public function showAvatar(Request $request): StreamedResponse
    {
        $path = UserAvatarStore::presentPath($request->user());
        abort_if($path === null, 404);

        $disk = UserAvatarStore::disk();

        return $disk->response($path, null, [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
        ]);
    }

    /** @return array<string, mixed> */
    private function avatarPayload(User $user): array
    {
        return [
            'present' => UserAvatarStore::presentPath($user) !== null,
            'url' => '/api/v1/auth/avatar',
        ];
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            throw new ApiException('CURRENT_PASSWORD_MISMATCH', 422);
        }

        $user->forceFill(['password' => Hash::make($request->new_password)])->save();

        // Revoke every other session; the current token stays valid (§6).
        $currentId = $user->currentAccessToken()->id;
        $user->tokens()->where('id', '!=', $currentId)->delete();

        return response()->json(['data' => ['changed' => true]]);
    }

    private function sessionPayload(User $user, Membership $membership, string $token): array
    {
        return [
            'token' => $token,
            'user' => $this->identityPayload($user, $membership),
            'agency' => $this->agencyPayload($membership),
            'membership' => $this->membershipPayload($membership),
        ];
    }

    private function identityPayload(User $user, ?Membership $membership = null): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => $user->locale,
            'roles' => $membership?->roleKeys() ?? [],
            'permissions' => $membership?->permissions() ?? [],
            // BE-018 (DEC-035, D7): the identity's own last sign-in
            // moment (stamped at every successful login).
            'last_login_at' => $user->last_login_at?->toISOString(),
            // FE-053: profile picture presence; the image streams
            // through GET /auth/avatar, path stays internal.
            'has_avatar' => UserAvatarStore::presentPath($user) !== null,
        ];
    }

    private function agencyPayload(Membership $membership): array
    {
        $agency = $membership->agency;

        return [
            'id' => $agency->id,
            'name' => $agency->name,
            'slug' => $agency->slug,
            'base_currency' => $agency->base_currency,
            'timezone' => $agency->timezone,
        ];
    }
}
