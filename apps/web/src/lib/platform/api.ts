/**
 * Platform Console API client — FE-040 (DEC-040)
 */

import { getBackendApiUrl } from "@/lib/auth/api";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import type {
  ApiErrorResponse,
  ApiErrorPayload,
  PlatformAgency,
  PlatformAuditLog,
  PlatformAccount,
  PlatformAccountCreatePayload,
  PlatformAccountUpdatePayload,
  PlatformAgencyDetail,
  PlatformAgencyUpdatePayload,
  PlatformDirectoryUser,
  PlatformDirectoryUserDetail,
  PlatformChangePasswordRequest,
  PlatformLoginRequest,
  PlatformLoginResponse,
  PlatformMeResponse,
  PlatformOverview,
  PlatformPaginated,
  PlatformSession,
  PlatformUser,
} from "./types";

/* ---------- backend (server-side) ---------- */

export function normalizeBackendBaseUrl(url: string): string {
  return url.trim().replace(/\/+$/, "").replace(/\/v1$/, "");
}

export async function backendPlatformLogin(
  req: PlatformLoginRequest,
  locale = "en"
): Promise<
  | { success: true; data: PlatformLoginResponse["data"] }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/platform/auth/login`;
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
      const errResponse = body as ApiErrorResponse | null;
      const error: ApiErrorPayload = errResponse?.error || {
        code: res.status === 401 ? "INVALID_CREDENTIALS" : "UNKNOWN",
        message: errResponse?.error?.message || "Login failed.",
      };
      return { success: false, status: res.status, error };
    }
    return { success: true, data: (body as PlatformLoginResponse).data };
  } catch (err: unknown) {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." },
    };
  }
}

export async function backendPlatformGetMe(
  token: string,
  locale = "en"
): Promise<
  | { success: true; data: PlatformUser }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/platform/auth/me`;
  try {
    const res = await fetch(url, {
      method: "GET",
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: "application/json",
        "Accept-Language": locale,
      },
    });
    const body = await res.json().catch(() => null);
    if (!res.ok) {
      const errResponse = body as ApiErrorResponse | null;
      return {
        success: false,
        status: res.status,
        error: errResponse?.error || { code: "UNAUTHENTICATED", message: "Unauthenticated." },
      };
    }
    return { success: true, data: (body as PlatformMeResponse).data };
  } catch (err: unknown) {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." },
    };
  }
}

export async function backendPlatformLogout(token: string): Promise<boolean> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/platform/auth/logout`;
  try {
    const res = await fetch(url, {
      method: "POST",
      headers: { Authorization: `Bearer ${token}`, Accept: "application/json" },
    });
    return res.ok || res.status === 204;
  } catch {
    return false;
  }
}

export async function backendPlatformChangePassword(
  token: string,
  payload: PlatformChangePasswordRequest,
  locale = "en"
): Promise<
  | { success: true; data: { changed: boolean } }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/platform/auth/change-password`;
  try {
    const res = await fetch(url, {
      method: "POST",
      headers: {
        Authorization: `Bearer ${token}`,
        "Content-Type": "application/json",
        Accept: "application/json",
        "Accept-Language": locale,
      },
      body: JSON.stringify(payload),
    });
    const body = await res.json().catch(() => null);
    if (!res.ok) {
      const errResponse = body as ApiErrorResponse | null;
      return {
        success: false,
        status: res.status,
        error: errResponse?.error || { code: "UNKNOWN", message: "Failed." },
      };
    }
    return { success: true, data: (body as { data: { changed: boolean } }).data };
  } catch (err: unknown) {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." },
    };
  }
}

/* ---------- client-side ---------- */

function clientError(body: ApiErrorResponse | null): { code: string; message?: string; details?: Record<string, string[]> | null } {
  return {
    code: body?.error?.code || "UNKNOWN",
    message: body?.error?.message,
    details: body?.error?.details,
  };
}

export async function clientPlatformLogin(
  req: PlatformLoginRequest,
  locale = "en"
): Promise<
  | { success: true; session: PlatformSession }
  | { success: false; code: string; message?: string; details?: Record<string, string[]> | null }
> {
  try {
    const res = await fetch("/api/platform/auth/login", {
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
      const e = clientError(body as ApiErrorResponse | null);
      return { success: false, code: e.code, message: e.message, details: e.details };
    }
    const data = (body as { data: { platform_user: PlatformUser } }).data;
    const session: PlatformSession = { platformUser: data.platform_user };
    return { success: true, session };
  } catch (err: unknown) {
    return {
      success: false,
      code: "NETWORK_ERROR",
      message: err instanceof Error ? err.message : "Network error.",
    };
  }
}

export async function clientPlatformLogout(): Promise<void> {
  try {
    await fetch("/api/platform/auth/logout", { method: "POST", headers: { Accept: "application/json" } });
  } catch {
    // best effort
  }
}

export async function clientPlatformGetMe(
  locale = "en"
): Promise<
  | { success: true; platformUser: PlatformUser }
  | { success: false; code: string; message?: string }
> {
  try {
    const res = await fetch("/api/platform/auth/me", { headers: { Accept: "application/json", "Accept-Language": locale } });
    if (!res.ok) {
      const body = await res.json().catch(() => null);
      const error = (body as ApiErrorResponse | null)?.error;
      return { success: false, code: error?.code || "UNAUTHENTICATED", message: error?.message };
    }
    const body = (await res.json()) as { data: PlatformUser };
    return { success: true, platformUser: body.data };
  } catch (err: unknown) {
    return { success: false, code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." };
  }
}

export async function clientPlatformChangePassword(
  current_password: string,
  new_password: string,
  locale = "en"
): Promise<
  | { success: true }
  | { success: false; code: string; message?: string }
> {
  try {
    const res = await fetch("/api/platform/auth/change-password", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json", "Accept-Language": locale },
      body: JSON.stringify({ current_password, new_password }),
    });
    expireSessionIfUnauthorized("platform", res.status, "/api/platform/auth/change-password");
    if (!res.ok) {
      const body = await res.json().catch(() => null);
      const error = (body as ApiErrorResponse | null)?.error;
      return { success: false, code: error?.code || "UNKNOWN", message: error?.message };
    }
    return { success: true };
  } catch (err: unknown) {
    return { success: false, code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." };
  }
}

/* ---------- agency helpers (client-side) ---------- */

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(path, {
    ...init,
    headers: {
      Accept: "application/json",
      ...(init?.body ? { "Content-Type": "application/json" } : {}),
      ...(init?.headers || {}),
    },
  });
  expireSessionIfUnauthorized("platform", res.status, path);
  const body = await res.json().catch(() => null);
  if (!res.ok) {
    const err = new Error(body?.error?.message || `Request failed (${res.status})`) as Error & {
      code?: string;
      status?: number;
      details?: Record<string, string[]> | null;
    };
    err.code = body?.error?.code;
    err.status = res.status;
    err.details = body?.error?.details;
    throw err;
  }
  return body as T;
}

function queryString(params: Record<string, string | number | undefined>) {
  const qs = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== "" && v !== null) qs.set(k, String(v));
  });
  const q = qs.toString();
  return q ? `?${q}` : "";
}

export async function getPlatformOverview() {
  const res = await request<{ data: PlatformOverview }>("/api/platform/overview");
  return res.data;
}

export async function listPlatformAuditLogsPage(params: Record<string, string | number | undefined> = {}) {
  return request<PlatformPaginated<PlatformAuditLog>>(`/api/platform/audit-logs${queryString(params)}`);
}

export async function listPlatformAgenciesPage(params: Record<string, string | number | undefined> = {}) {
  return request<PlatformPaginated<PlatformAgency>>(`/api/platform/agencies${queryString(params)}`);
}

export async function getPlatformAgency(id: number) {
  const res = await request<{ data: PlatformAgencyDetail }>(`/api/platform/agencies/${id}`);
  return res.data;
}

export async function updatePlatformAgency(id: number, payload: PlatformAgencyUpdatePayload) {
  const res = await request<{ data: PlatformAgencyDetail }>(`/api/platform/agencies/${id}`, {
    method: "PATCH",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function createPlatformAgency(payload: Record<string, unknown>) {
  const res = await request<{ data: PlatformAgency }>(`/api/platform/agencies`, {
    method: "POST",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function lockPlatformAgency(id: number) {
  const res = await request<{ data: PlatformAgency }>(`/api/platform/agencies/${id}/lock`, {
    method: "POST",
  });
  return res.data;
}

export async function unlockPlatformAgency(id: number) {
  const res = await request<{ data: PlatformAgency }>(`/api/platform/agencies/${id}/unlock`, {
    method: "POST",
  });
  return res.data;
}

export async function deletePlatformAgency(id: number, slug: string) {
  const res = await request<{ data: { deleted: boolean; id: number } }>(`/api/platform/agencies/${id}`, {
    method: "DELETE",
    body: JSON.stringify({ slug }),
  });
  return res.data;
}

/* ---------- cross-agency users (SA-4, contract §5.5) ---------- */

export async function listPlatformUsersPage(params: Record<string, string | number | undefined> = {}) {
  return request<PlatformPaginated<PlatformDirectoryUser>>(`/api/platform/users${queryString(params)}`);
}

export async function getPlatformUser(id: number) {
  const res = await request<{ data: PlatformDirectoryUserDetail }>(`/api/platform/users/${id}`);
  return res.data;
}

export async function deactivatePlatformUser(id: number) {
  const res = await request<{ data: PlatformDirectoryUserDetail }>(`/api/platform/users/${id}/deactivate`, {
    method: "POST",
  });
  return res.data;
}

export async function reactivatePlatformUser(id: number) {
  const res = await request<{ data: PlatformDirectoryUserDetail }>(`/api/platform/users/${id}/reactivate`, {
    method: "POST",
  });
  return res.data;
}

/* ---------- platform accounts (SA-4, contract §5.5) ---------- */

export async function listPlatformAccountsPage(params: Record<string, string | number | undefined> = {}) {
  return request<PlatformPaginated<PlatformAccount>>(`/api/platform/accounts${queryString(params)}`);
}

export async function createPlatformAccount(payload: PlatformAccountCreatePayload) {
  const res = await request<{ data: PlatformAccount }>(`/api/platform/accounts`, {
    method: "POST",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function updatePlatformAccount(id: number, payload: PlatformAccountUpdatePayload) {
  const res = await request<{ data: PlatformAccount }>(`/api/platform/accounts/${id}`, {
    method: "PATCH",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function deactivatePlatformAccount(id: number) {
  const res = await request<{ data: PlatformAccount }>(`/api/platform/accounts/${id}/deactivate`, {
    method: "POST",
  });
  return res.data;
}

export async function reactivatePlatformAccount(id: number) {
  const res = await request<{ data: PlatformAccount }>(`/api/platform/accounts/${id}/reactivate`, {
    method: "POST",
  });
  return res.data;
}

export type PlatformAvatarResult =
  | { success: true; present: boolean }
  | { success: false; code: string };

/** FE-053: upload/replace the platform account profile picture. */
export async function uploadPlatformAvatar(file: File): Promise<PlatformAvatarResult> {
  try {
    const form = new FormData();
    form.append("file", file);
    const res = await fetch("/api/platform/auth/avatar", {
      method: "POST",
      headers: { Accept: "application/json" },
      body: form,
    });
    const body = await res.json().catch(() => null);
    if (!res.ok) return { success: false, code: body?.error?.code || "REQUEST_FAILED" };
    return { success: true, present: Boolean(body?.data?.avatar?.present) };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}

/** FE-053: remove the platform account profile picture (idempotent). */
export async function deletePlatformAvatar(): Promise<PlatformAvatarResult> {
  try {
    const res = await fetch("/api/platform/auth/avatar", {
      method: "DELETE",
      headers: { Accept: "application/json" },
    });
    const body = await res.json().catch(() => null);
    if (!res.ok) return { success: false, code: body?.error?.code || "REQUEST_FAILED" };
    return { success: true, present: Boolean(body?.data?.avatar?.present) };
  } catch {
    return { success: false, code: "NETWORK_ERROR" };
  }
}
