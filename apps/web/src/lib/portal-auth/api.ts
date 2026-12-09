/**
 * Server-side calls to the real Portal auth API — FE-013.
 * Used only by the BFF route handlers; mirrors lib/auth/api.ts.
 */

import { getBackendApiUrl } from "@/lib/auth/api";
import type {
  PortalAgencyMembership,
  PortalBackendInvitationOnly,
  PortalLoginRequest,
  PortalLoginResponse,
  PortalMembership,
} from "./types";

type ApiErrorPayload = { code: string; message: string };

export async function backendPortalLogin(
  req: PortalLoginRequest,
  locale = "en"
): Promise<
  | {
      success: true;
      data: PortalLoginResponse["data"] | PortalBackendInvitationOnly;
    }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/portal/auth/login`;

  try {
    const res = await fetch(url, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "Accept-Language": locale,
      },
      body: JSON.stringify(req),
    });

    const body = await res.json().catch(() => null);

    if (!res.ok) {
      const error: ApiErrorPayload = body?.error || {
        code: "LOGIN_FAILED",
        message: "Portal login failed.",
      };
      return { success: false, status: res.status, error };
    }

    return {
      success: true,
      data: (body as PortalLoginResponse).data as
        | PortalLoginResponse["data"]
        | PortalBackendInvitationOnly,
    };
  } catch {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: "Cannot reach the API." },
    };
  }
}

/**
 * FE-038: the identity's memberships, for the Portal agency switcher.
 * Mirrors the staff call (lib/auth backendGetMemberships): the list
 * endpoint is the shared GET /v1/auth/memberships (Sanctum-auth, no
 * ability split); the Portal BFF keeps only `client` memberships,
 * exactly like the staff BFF keeps only `staff` ones.
 */
export async function backendPortalGetMemberships(
  token: string,
  locale = "en"
): Promise<
  | { success: true; data: PortalAgencyMembership[] }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/auth/memberships`;

  try {
    const res = await fetch(url, {
      method: "GET",
      headers: {
        Accept: "application/json",
        "Accept-Language": locale,
        Authorization: `Bearer ${token}`,
      },
    });

    const body = await res.json().catch(() => null);

    if (!res.ok) {
      const error: ApiErrorPayload = body?.error || {
        code: "MEMBERSHIPS_FAILED",
        message: "Could not load memberships.",
      };
      return { success: false, status: res.status, error };
    }

    return { success: true, data: (body as { data: PortalAgencyMembership[] }).data };
  } catch {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: "Cannot reach the API." },
    };
  }
}

/**
 * FE-038: switch the Portal session to another client membership via
 * the existing backend endpoint POST /v1/portal/auth/switch-agency
 * (Portal mirror of the staff switch). The response is the Portal
 * session payload — a NEW token plus client / agency / membership —
 * and the BFF rotates the portal_token cookie with it.
 */
export async function backendPortalSwitchAgency(
  token: string,
  membershipId: number,
  locale = "en"
): Promise<
  | {
      success: true;
      data: PortalLoginResponse["data"] & { membership?: PortalMembership | null };
    }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/portal/auth/switch-agency`;

  try {
    const res = await fetch(url, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "Accept-Language": locale,
        Authorization: `Bearer ${token}`,
      },
      body: JSON.stringify({ membership_id: membershipId }),
    });

    const body = await res.json().catch(() => null);

    if (!res.ok) {
      const error: ApiErrorPayload = body?.error || {
        code: "SWITCH_FAILED",
        message: "Could not switch agency.",
      };
      return { success: false, status: res.status, error };
    }

    return { success: true, data: (body as PortalLoginResponse).data };
  } catch {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: "Cannot reach the API." },
    };
  }
}
