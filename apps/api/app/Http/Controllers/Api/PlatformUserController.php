<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PlatformIdentityResource;
use App\Models\Membership;
use App\Models\User;
use App\Support\PlatformAudit;
use App\Support\Tenant;
use App\Support\UserAvatarStore;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Platform Console cross-agency user management (BE-027, SA-4,
 * DEC-040 D4 level b): look a person up across every agency, and
 * deactivate / reactivate the identity itself with immediate token
 * revocation. Membership-level deactivation stays the agency
 * Owner/Admin's job inside Workspace; no password is ever set for
 * somebody else from this surface.
 *
 * Every read runs inside Tenant::bypass(): identities and their
 * memberships span tenants by design, and each query is either on
 * the identity table or filtered by the one user_id addressed.
 */
class PlatformUserController extends Controller
{
    /** Stream an identity's profile picture (FE-059); 404 when none. */
    public function showAvatar(int $userId): StreamedResponse
    {
        // Bypass reason: identities span tenants by design in the
        // Platform Console; the route is permission-gated.
        $user = Tenant::bypass(fn () => User::query()->find($userId));
        abort_if($user === null, 404);

        return UserAvatarStore::stream($user);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        // Bypass reason: the console searches identities across the
        // whole platform; membership counters must count memberships
        // in every agency, so the count subqueries run unscoped.
        $users = Tenant::bypass(fn () => User::query()
            ->when($request->filled('email'), fn ($query) => $query
                ->where('email', $request->string('email')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.$request->string('search').'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->withCount([
                'memberships',
                // Active means usable: a membership in a soft-deleted
                // agency grants nothing (login excludes it, BE-026),
                // so it must not read as active here while the detail
                // flags the agency deleted (FIX-090). The total still
                // counts it, matching the detail list. whereHas uses
                // the agency relation's soft-delete scope.
                'memberships as active_memberships_count' => fn ($query) => $query
                    ->where('is_active', true)
                    ->whereHas('agency'),
                // FIX-091: explicit deleted-agency count so the list
                // can label it instead of leaving "0 active" to be
                // misread as the person's status.
                'memberships as deleted_agency_memberships_count' => fn ($query) => $query
                    ->whereHas('agency', fn ($agency) => $agency
                        ->withTrashed()
                        ->whereNotNull('deleted_at')),
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(min($request->integer('per_page', 15), 100)));

        return PlatformIdentityResource::collection($users);
    }

    public function show(int $userId): PlatformIdentityResource
    {
        $user = $this->findUser($userId);
        $this->attachMemberships($user);

        return new PlatformIdentityResource($user);
    }

    /**
     * Deactivate the identity (D4): login is refused from now on
     * (ACCOUNT_DISABLED) and every live token — staff, Portal,
     * selection, invitation — is deleted in the same transaction,
     * so open sessions die immediately instead of expiring on
     * their own schedule. ResolveTenant also refuses a token that
     * somehow survives, belt and braces. Memberships themselves
     * are untouched: reactivating restores access as it was.
     */
    public function deactivate(Request $request, int $userId): PlatformIdentityResource
    {
        $user = $this->findUser($userId);

        if ($user->is_active) {
            DB::transaction(function () use ($user, $request) {
                $user->forceFill(['is_active' => false])->save();
                $user->tokens()->delete();

                // Audit (BE-025, SA-5) in the same transaction.
                PlatformAudit::record(
                    $request->user(),
                    PlatformAudit::USER_DEACTIVATED,
                    PlatformAudit::TARGET_USER,
                    $user->id,
                    $user->email,
                    ['name' => $user->name],
                    $request->ip(),
                );
            });

            Log::info('Identity deactivated from the Platform Console.', [
                'user_id' => $user->id,
                'platform_user_id' => $request->user()->id,
            ]);
        }

        $this->attachMemberships($user);

        return new PlatformIdentityResource($user);
    }

    /**
     * Reactivate the identity. Old tokens are NOT restored — the
     * person signs in again, consistent with agency unlock (D3).
     */
    public function reactivate(Request $request, int $userId): PlatformIdentityResource
    {
        $user = $this->findUser($userId);

        if (! $user->is_active) {
            DB::transaction(function () use ($user, $request) {
                $user->forceFill(['is_active' => true])->save();

                PlatformAudit::record(
                    $request->user(),
                    PlatformAudit::USER_REACTIVATED,
                    PlatformAudit::TARGET_USER,
                    $user->id,
                    $user->email,
                    ['name' => $user->name],
                    $request->ip(),
                );
            });

            Log::info('Identity reactivated from the Platform Console.', [
                'user_id' => $user->id,
                'platform_user_id' => $request->user()->id,
            ]);
        }

        $this->attachMemberships($user);

        return new PlatformIdentityResource($user);
    }

    /**
     * Every membership of the identity across agencies, agency lock
     * state included; a soft-deleted agency still shows (flagged
     * `is_deleted`) so support can see where the person belonged.
     */
    private function attachMemberships(User $user): void
    {
        // Bypass reason: the console inspects one identity across
        // the tenant boundary by design; the query is filtered by
        // exactly this user_id.
        $user->detailMemberships = Tenant::bypass(fn () => Membership::query()
            ->where('user_id', $user->id)
            ->with([
                'agency' => fn ($query) => $query->withTrashed()
                    ->select('id', 'name', 'slug', 'is_locked', 'deleted_at'),
                'client:id,name',
                'roles:id,key',
            ])
            ->orderBy('agency_id')
            ->orderBy('id')
            ->get());
    }

    private function findUser(int $userId): User
    {
        $user = User::find($userId);

        if (! $user) {
            throw new ApiException('NOT_FOUND', 404);
        }

        return $user;
    }
}
