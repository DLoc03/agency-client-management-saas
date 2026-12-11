<?php

namespace App\Support;

use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;

/**
 * The single write point for the Platform Console audit log
 * (BE-025, SA-5, DEC-040) — the Notifier pattern applied to the
 * platform realm. Every state-changing platform action records
 * exactly one row here; SA-3/SA-4 add their action keys to this
 * class instead of writing the table directly.
 *
 * Rules enforced here so no call site can get them wrong:
 * - The actor is snapshotted (id + name + email + role at action
 *   time) with no foreign key (E7): rows survive the account.
 * - Action keys are stable machine codes; the FE translates them.
 * - Metadata is scrubbed recursively: any key naming a password,
 *   token or secret is dropped before the row is written, so a
 *   careless call site cannot leak credentials into the log.
 * - Callers record inside the same DB transaction as the action
 *   itself whenever the action has one, so the trace and the
 *   change commit or roll back together.
 */
class PlatformAudit
{
    public const AGENCY_CREATED = 'agency.created';

    public const AGENCY_UPDATED = 'agency.updated';

    public const AGENCY_LOCKED = 'agency.locked';

    public const AGENCY_UNLOCKED = 'agency.unlocked';

    public const AGENCY_DELETED = 'agency.deleted';

    public const USER_DEACTIVATED = 'user.deactivated';

    public const USER_REACTIVATED = 'user.reactivated';

    public const ACCOUNT_CREATED = 'account.created';

    public const ACCOUNT_UPDATED = 'account.updated';

    public const ACCOUNT_DEACTIVATED = 'account.deactivated';

    public const ACCOUNT_REACTIVATED = 'account.reactivated';

    public const TARGET_AGENCY = 'agency';

    public const TARGET_USER = 'user';

    public const TARGET_ACCOUNT = 'account';

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        PlatformUser $actor,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        ?string $targetLabel = null,
        array $metadata = [],
        ?string $ipAddress = null,
    ): PlatformAuditLog {
        return PlatformAuditLog::create([
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_email' => $actor->email,
            'actor_role' => $actor->role,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'metadata' => self::scrub($metadata),
            'ip_address' => $ipAddress,
        ]);
    }

    /**
     * Drop secret-bearing keys at any depth. Matching is on the key
     * name only; values of ordinary keys pass through untouched.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private static function scrub(array $metadata): array
    {
        $clean = [];

        foreach ($metadata as $key => $value) {
            if (is_string($key) && preg_match('/password|token|secret/i', $key) === 1) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::scrub($value) : $value;
        }

        return $clean;
    }
}
