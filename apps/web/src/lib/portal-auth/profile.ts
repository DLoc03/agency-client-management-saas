/**
 * Client-side calls to the Next.js BFF profile routes.
 *
 * Profile PATCH goes through the existing Portal BFF route
 * `PATCH /api/portal/auth/profile` (portalProxyToBackend → backend
 * `PATCH /portal/auth/profile`); no duplicate route is created.
 * Change-password goes through the new Portal BFF route
 * `POST /api/portal/auth/change-password`.
 */
import type { PortalClient, PortalMembership } from "./types";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";

/**
 * Client-side call to Next.js BFF: PATCH /api/portal/auth/profile
 * Updates the user's locale on the backend. Non-blocking: failures
 * are swallowed so the UI language change is never blocked.
 */
export async function updateProfileLocale(locale: string): Promise<void> {
  try {
    await fetch("/api/portal/auth/profile", {
      method: "PATCH",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({ locale }),
    });
  } catch {
    // Non-blocking — the UI language already changed.
  }
}

/** Portal `PATCH /portal/auth/profile` response payload (identity + bound membership, DEC-035 D2). */
export interface PortalProfilePatchResponse {
  id: number;
  /** FIX-062/QA-012: a previously-returned top-level `client_id` may be empty; never read client info from it. */
  client_id: number | null;
  name: string;
  email: string;
  locale: "en" | "vi";
  last_login_at?: string | null;
  has_avatar?: boolean;
  membership?: PortalMembership | null;
}

export type PortalProfilePatchResult =
  | { success: true; data: PortalProfilePatchResponse }
  | { success: false; code: string; message?: string };

/**
 * Update the caller's display name via PATCH /api/portal/auth/profile.
 * Returns the updated identity + membership so the caller can refresh
 * session state from the response (no second call).
 */
export async function updateProfileName(
  name: string
): Promise<PortalProfilePatchResult> {
  try {
    const res = await fetch("/api/portal/auth/profile", {
      method: "PATCH",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({ name }),
    });
    expireSessionIfUnauthorized("portal", res.status, "/api/portal/auth/profile");
    const body = await res.json().catch(() => null);
    if (!res.ok) {
      return {
        success: false,
        code: body?.error?.code || "REQUEST_FAILED",
        message: body?.error?.message,
      };
    }
    return { success: true, data: body.data as PortalProfilePatchResponse };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}

export type PortalChangePasswordResult =
  | { success: true }
  | { success: false; code: string; message?: string };

/**
 * Change the caller's password via POST /api/portal/auth/change-password.
 * Wrong current password → 422 `CURRENT_PASSWORD_MISMATCH` (localized
 * upstream); success revokes every other token of the identity while the
 * current session token stays valid. Raw API messages are not surfaced.
 */
export async function changePassword(
  currentPassword: string,
  newPassword: string
): Promise<PortalChangePasswordResult> {
  try {
    const res = await fetch("/api/portal/auth/change-password", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({
        current_password: currentPassword,
        new_password: newPassword,
      }),
    });
    expireSessionIfUnauthorized("portal", res.status, "/api/portal/auth/change-password");
    const body = await res.json().catch(() => null);
    if (!res.ok) {
      return {
        success: false,
        code: body?.error?.code || "REQUEST_FAILED",
        message: body?.error?.message,
      };
    }
    return { success: true };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}

/** Keep session `client` fields in sync with a profile PATCH response. */
export function mergeProfileUpdate(
  client: PortalClient,
  data: PortalProfilePatchResponse
): PortalClient {
  return {
    ...client,
    name: data.name ?? client.name,
    email: data.email ?? client.email,
    locale: data.locale ?? client.locale,
    last_login_at: data.last_login_at ?? client.last_login_at ?? null,
    has_avatar: data.has_avatar ?? client.has_avatar ?? false,
  };
}

export type PortalAvatarResult =
  | { success: true; present: boolean }
  | { success: false; code: string };

/** FE-052: upload/replace the identity profile picture (multipart). */
export async function uploadAvatar(file: File): Promise<PortalAvatarResult> {
  try {
    const form = new FormData();
    form.append("file", file);
    const res = await fetch("/api/portal/auth/avatar", {
      method: "POST",
      headers: { Accept: "application/json" },
      body: form,
    });
    expireSessionIfUnauthorized("portal", res.status, "/api/portal/auth/avatar");
    const body = await res.json().catch(() => null);
    if (!res.ok) return { success: false, code: body?.error?.code || "REQUEST_FAILED" };
    return { success: true, present: Boolean(body?.data?.avatar?.present) };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}

/** FE-052: remove the identity profile picture (idempotent). */
export async function deleteAvatar(): Promise<PortalAvatarResult> {
  try {
    const res = await fetch("/api/portal/auth/avatar", {
      method: "DELETE",
      headers: { Accept: "application/json" },
    });
    expireSessionIfUnauthorized("portal", res.status, "/api/portal/auth/avatar");
    const body = await res.json().catch(() => null);
    if (!res.ok) return { success: false, code: body?.error?.code || "REQUEST_FAILED" };
    return { success: true, present: Boolean(body?.data?.avatar?.present) };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}
