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
use App\Support\AgencyLogoStore;
use App\Support\Tenant;
use App\Support\UserAvatarStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Client Portal authentication (DEC-018). The Portal no longer has
 * its own account table: clients sign in with the same single
 * identity, and Portal access is a client membership. Portal tokens
 * carry the `portal` ability and are bound to that membership.
 */
class PortalAuthController extends Controller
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
            Membership::KIND_CLIENT,
            fn (User $u, Membership $m, string $token) => $this->sessionPayload($u, $m, $token),
            $this->identityPayload($user),
        );

        return response()->json(['data' => $data]);
    }

    public function selectAgency(Request $request): JsonResponse
    {
        $data = $this->selectMembership(
            $request,
            Membership::KIND_CLIENT,
            fn (User $u, Membership $m, string $token) => $this->sessionPayload($u, $m, $token),
        );

        return response()->json(['data' => $data]);
    }

    public function switchAgency(Request $request): JsonResponse
    {
        $data = $this->selectMembership(
            $request,
            Membership::KIND_CLIENT,
            fn (User $u, Membership $m, string $token) => $this->sessionPayload($u, $m, $token),
        );

        return response()->json(['data' => $data]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    /**
     * Identity-level profile update (BE-013, DEC-031; extended by
     * BE-018, DEC-035) — Portal mirror of the staff endpoint. Locale
     * and name belong to the identity, not to any membership, so the
     * route sits outside the tenant middleware, exactly like the
     * staff surface. The shared request class also validates
     * `job_title` / `phone`, but a client membership carries no
     * internal job title: the Portal applies `name` / `locale` only
     * and never writes those two fields (DEC-035, D8). The response
     * is the identity payload plus the bound membership's payload
     * (D2), mirroring the staff surface.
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

        // FIX-062 (QA-012 finding 2): the identity payload is built
        // WITH the bound membership, like login and /me — without it
        // `client_id` came back null on this response only.
        $membership = $this->tokenBoundMembership($request);
        $payload = $this->identityPayload($user, $membership);
        if ($membership) {
            $payload['membership'] = $this->membershipPayload($membership);
        }

        return response()->json(['data' => $payload]);
    }

    /**
     * BE-018 (DEC-035, D3): Portal change-password, mirroring the
     * staff endpoint's semantics exactly — same shared request class,
     * same CURRENT_PASSWORD_MISMATCH code, same token policy (every
     * other token of the identity is revoked, the current one stays
     * valid). Revocation is identity-wide, so a staff session on
     * another device is signed out too; that matches the staff
     * behaviour by design.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            throw new ApiException('CURRENT_PASSWORD_MISMATCH', 422);
        }

        $user->forceFill(['password' => Hash::make($request->new_password)])->save();

        // Revoke every other session; the current token stays valid.
        $currentId = $user->currentAccessToken()->id;
        $user->tokens()->where('id', '!=', $currentId)->delete();

        return response()->json(['data' => ['changed' => true]]);
    }


    /**
     * FE-052: the identity's profile picture. Identity-level like
     * name/locale (DEC-035) — the route sits outside the tenant
     * middleware and only ever touches the caller's own avatar.
     * Upload replaces, delete is idempotent, the stream 404s when
     * no avatar exists; the storage path never leaves the backend.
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

    /**
     * Stream an agency member's profile picture for the Portal
     * (FE-059): the target must hold a membership in the token
     * agency (staff or client), so avatars never leak across
     * tenants. 404 when none is set.
     */
    public function showMemberAvatar(int $userId): StreamedResponse
    {
        $membership = Membership::query()->where('user_id', $userId)->first();
        abort_if($membership === null, 404);

        return UserAvatarStore::stream($membership->user);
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
            'url' => '/api/v1/portal/auth/avatar',
        ];
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $membership = Tenant::membership();

        return response()->json([
            'data' => [
                'client' => $this->identityPayload($user, $membership),
                'agency' => $this->agencyPayload($membership),
                'membership' => $this->membershipPayload($membership),
            ],
        ]);
    }

    private function sessionPayload(User $user, Membership $membership, string $token): array
    {
        return [
            'token' => $token,
            'client' => $this->identityPayload($user, $membership),
            'agency' => $this->agencyPayload($membership),
            'membership' => $this->membershipPayload($membership),
        ];
    }

    /**
     * The viewed agency's identity + white-label branding (BE-021,
     * DEC-039): the brand colour is a plain display value, and the
     * logo is exposed only as a presence flag — the image itself is
     * streamed by GET /portal/agency-logo, its storage path never
     * leaves the backend.
     */
    private function agencyPayload(Membership $membership): array
    {
        $agency = $membership->agency;

        return [
            'id' => $agency->id,
            'name' => $agency->name,
            'slug' => $agency->slug,
            'brand_color' => $agency->brand_color,
            'has_logo' => AgencyLogoStore::presentPath($agency) !== null,
        ];
    }

    private function identityPayload(User $user, ?Membership $membership = null): array
    {
        return [
            'id' => $user->id,
            'client_id' => $membership?->client_id,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => $user->locale,
            // BE-018 (DEC-035, D7): the identity's own last sign-in
            // moment (stamped at every successful login).
            'last_login_at' => $user->last_login_at?->toISOString(),
            // FE-052: profile picture presence only — the image is
            // streamed by GET /portal/auth/avatar, path stays internal.
            'has_avatar' => UserAvatarStore::presentPath($user) !== null,
        ];
    }
}
