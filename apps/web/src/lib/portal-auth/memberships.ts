/**
 * Client-side agency switching for the Portal header (FE-038).
 * Calls the Portal BFF (/api/portal/auth/memberships,
 * /api/portal/auth/switch-agency); the Sanctum token stays in the
 * httpOnly portal_token cookie, mirroring the staff AgencySwitcher
 * flow (FE-014) on the client membership kind.
 */

import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import type { PortalAgencyMembership } from "./types";

export async function fetchPortalMemberships(
  locale = "en"
): Promise<
  | { success: true; memberships: PortalAgencyMembership[] }
  | { success: false; code: string }
> {
  try {
    const res = await fetch("/api/portal/auth/memberships", {
      headers: { Accept: "application/json", "Accept-Language": locale },
    });
    expireSessionIfUnauthorized("portal", res.status, "/api/portal/auth/memberships");
    const body = await res.json().catch(() => null);
    if (!res.ok) {
      return { success: false, code: body?.error?.code || "REQUEST_FAILED" };
    }
    return { success: true, memberships: (body as { data: PortalAgencyMembership[] }).data };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}

export async function switchPortalAgency(
  membershipId: number,
  locale = "en"
): Promise<{ success: boolean; code?: string }> {
  try {
    const res = await fetch("/api/portal/auth/switch-agency", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "Accept-Language": locale,
      },
      body: JSON.stringify({ membership_id: membershipId }),
    });
    expireSessionIfUnauthorized("portal", res.status, "/api/portal/auth/switch-agency");
    if (!res.ok) {
      const body = await res.json().catch(() => null);
      return { success: false, code: body?.error?.code || "REQUEST_FAILED" };
    }
    return { success: true };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}
