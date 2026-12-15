<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StorePlatformAccountRequest;
use App\Http\Requests\Platform\UpdatePlatformAccountRequest;
use App\Http\Resources\PlatformAccountResource;
use App\Models\PlatformUser;
use App\Support\PlatformAudit;
use App\Support\UserAvatarStore;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Platform Console account management (BE-027, SA-4, DEC-040 D7
 * flipped): Super Admin only via `platform.accounts.manage` on
 * every route. Artisan `platform:create` stays the
 * bootstrap/recovery path; day-to-day creation, role assignment
 * and deactivation happen here, each leaving an audit row.
 *
 * Safety rails: an account cannot deactivate itself, and the last
 * active Super Admin can neither be deactivated nor demoted — the
 * console must never lock itself out of its own administration.
 */
class PlatformAccountController extends Controller
{
    /** Stream a platform account's profile picture (FE-059); 404 when none. */
    public function showAvatar(int $accountId): StreamedResponse
    {
        $account = PlatformUser::query()->find($accountId);
        abort_if($account === null, 404);

        return UserAvatarStore::stream($account);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $accounts = PlatformUser::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.$request->string('search').'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return PlatformAccountResource::collection($accounts);
    }

    public function store(StorePlatformAccountRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $account = DB::transaction(function () use ($validated, $request) {
            // The model's `hashed` cast hashes the plain password.
            $account = PlatformUser::create($validated);

            // Audit in the same transaction; name/email/role only —
            // the password never reaches the log (PlatformAudit
            // scrubs secret-bearing keys anyway).
            PlatformAudit::record(
                $request->user(),
                PlatformAudit::ACCOUNT_CREATED,
                PlatformAudit::TARGET_ACCOUNT,
                $account->id,
                $account->email,
                ['name' => $account->name, 'role' => $account->role],
                $request->ip(),
            );

            return $account;
        });

        Log::info('Platform account created from the Platform Console.', [
            'account_id' => $account->id,
            'platform_user_id' => $request->user()->id,
        ]);

        return (new PlatformAccountResource($account))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdatePlatformAccountRequest $request, int $accountId): PlatformAccountResource
    {
        $account = $this->findAccount($accountId);
        $validated = $request->validated();

        if (isset($validated['role'])
            && $validated['role'] !== PlatformUser::ROLE_SUPER_ADMIN
            && $account->role === PlatformUser::ROLE_SUPER_ADMIN
            && $account->is_active) {
            $this->guardLastSuperAdmin();
        }

        $changes = [];
        foreach ($validated as $field => $value) {
            if ($account->{$field} !== $value) {
                $changes[$field] = ['from' => $account->{$field}, 'to' => $value];
            }
        }

        if ($changes !== []) {
            DB::transaction(function () use ($account, $validated, $changes, $request) {
                $account->fill($validated)->save();

                PlatformAudit::record(
                    $request->user(),
                    PlatformAudit::ACCOUNT_UPDATED,
                    PlatformAudit::TARGET_ACCOUNT,
                    $account->id,
                    $account->email,
                    ['changes' => $changes],
                    $request->ip(),
                );
            });

            Log::info('Platform account updated from the Platform Console.', [
                'account_id' => $account->id,
                'platform_user_id' => $request->user()->id,
                'fields' => array_keys($changes),
            ]);
        }

        return new PlatformAccountResource($account);
    }

    public function deactivate(Request $request, int $accountId): PlatformAccountResource
    {
        $account = $this->findAccount($accountId);

        if ($account->id === $request->user()->id) {
            throw new ApiException('CANNOT_DEACTIVATE_SELF', 422);
        }

        if ($account->is_active) {
            if ($account->role === PlatformUser::ROLE_SUPER_ADMIN) {
                $this->guardLastSuperAdmin();
            }

            DB::transaction(function () use ($account, $request) {
                // BE-022 mechanism: is_active=false + every token
                // revoked immediately; EnsurePlatformAccountActive
                // kills any token that somehow survives.
                $account->deactivate();

                PlatformAudit::record(
                    $request->user(),
                    PlatformAudit::ACCOUNT_DEACTIVATED,
                    PlatformAudit::TARGET_ACCOUNT,
                    $account->id,
                    $account->email,
                    ['name' => $account->name, 'role' => $account->role],
                    $request->ip(),
                );
            });

            Log::info('Platform account deactivated from the Platform Console.', [
                'account_id' => $account->id,
                'platform_user_id' => $request->user()->id,
            ]);
        }

        return new PlatformAccountResource($account);
    }

    public function reactivate(Request $request, int $accountId): PlatformAccountResource
    {
        $account = $this->findAccount($accountId);

        if (! $account->is_active) {
            DB::transaction(function () use ($account, $request) {
                $account->forceFill(['is_active' => true])->save();

                PlatformAudit::record(
                    $request->user(),
                    PlatformAudit::ACCOUNT_REACTIVATED,
                    PlatformAudit::TARGET_ACCOUNT,
                    $account->id,
                    $account->email,
                    ['name' => $account->name, 'role' => $account->role],
                    $request->ip(),
                );
            });

            Log::info('Platform account reactivated from the Platform Console.', [
                'account_id' => $account->id,
                'platform_user_id' => $request->user()->id,
            ]);
        }

        return new PlatformAccountResource($account);
    }

    /**
     * The console must always keep at least one active Super Admin:
     * demoting or deactivating the last one is refused.
     */
    private function guardLastSuperAdmin(): void
    {
        $activeSuperAdmins = PlatformUser::query()
            ->where('role', PlatformUser::ROLE_SUPER_ADMIN)
            ->where('is_active', true)
            ->count();

        if ($activeSuperAdmins <= 1) {
            throw new ApiException('PLATFORM_LAST_SUPER_ADMIN', 422);
        }
    }

    private function findAccount(int $accountId): PlatformUser
    {
        $account = PlatformUser::find($accountId);

        if (! $account) {
            throw new ApiException('NOT_FOUND', 404);
        }

        return $account;
    }
}
