<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated platform account must not keep using a live token
 * (BE-022, DEC-040). Deactivation already deletes the account's tokens
 * (PlatformUser::deactivate()); this middleware is the second line of
 * defence for a token that somehow survives — e.g. `is_active` flipped
 * directly in the database — and kills it on first use.
 */
class EnsurePlatformAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof PlatformUser && ! $user->is_active) {
            $user->currentAccessToken()?->delete();

            throw new ApiException('ACCOUNT_DISABLED', 403);
        }

        return $next($request);
    }
}
