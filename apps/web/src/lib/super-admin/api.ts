/**
 * Super Admin API client — FE-027
 */

import { getBackendApiUrl } from "@/lib/auth/api";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import type {
  ApiErrorResponse,
  ApiErrorPayload,
  SuperAdmin,
  SuperAdminAgency,
  SuperAdminChangePasswordRequest,
  SuperAdminLoginRequest,
  SuperAdminLoginResponse,
  SuperAdminMeResponse,
  SuperAdminPaginated,
  SuperAdminSession,
} from "./types";
import { SUPER_ADMIN_TOKEN_STORAGE_KEY } from "./types";

/* ---------- backend (server-side) ---------- */

export function normalizeBackendBaseUrl(url: string): string {
  return url.trim().replace(/\/+$/, "").replace(/\/v1$/, "");
}

export function getBackendApiUrlWrapped(): string {
  return getBackendApiUrl();
}

export async function backendSuperAdminLogin(
  req: SuperAdminLoginRequest,
  locale = "en"
): Promise<
  | { success: true; data: SuperAdminLoginResponse["data"] }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/super-admin/auth/login`;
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
    return { success: true, data: (body as SuperAdminLoginResponse).data };
  } catch (err: unknown) {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." },
    };
  }
}

export async function backendSuperAdminGetMe(
  token: string,
  locale = "en"
): Promise<
  | { success: true; data: SuperAdmin }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/super-admin/auth/me`;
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
    return { success: true, data: (body as SuperAdminMeResponse).data };
  } catch (err: unknown) {
    return {
      success: false,
      status: 500,
      error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." },
    };
  }
}

export async function backendSuperAdminLogout(token: string): Promise<boolean> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/super-admin/auth/logout`;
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

export async function backendSuperAdminChangePassword(
  token: string,
  payload: SuperAdminChangePasswordRequest,
  locale = "en"
): Promise<
  | { success: true; data: { changed: boolean } }
  | { success: false; status: number; error: ApiErrorPayload }
> {
  const baseUrl = getBackendApiUrl();
  const url = `${baseUrl}/v1/super-admin/auth/change-password`;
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

export async function clientSuperAdminLogin(
  req: SuperAdminLoginRequest,
  locale = "en"
): Promise<
  | { success: true; session: SuperAdminSession }
  | { success: false; code: string; message?: string; details?: Record<string, string[]> | null }
> {
  try {
    const res = await fetch("/api/super-admin/auth/login", {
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
    const data = (body as { data: { super_admin: SuperAdmin } }).data;
    const session: SuperAdminSession = { superAdmin: data.super_admin };
    return { success: true, session };
  } catch (err: unknown) {
    return {
      success: false,
      code: "NETWORK_ERROR",
      message: err instanceof Error ? err.message : "Network error.",
    };
  }
}

export async function clientSuperAdminLogout(): Promise<void> {
  try {
    await fetch("/api/super-admin/auth/logout", { method: "POST", headers: { Accept: "application/json" } });
  } catch {
    // best effort
  }
}

export async function clientSuperAdminGetMe(
  locale = "en"
): Promise<
  | { success: true; superAdmin: SuperAdmin }
  | { success: false; code: string; message?: string }
> {
  try {
    const res = await fetch("/api/super-admin/auth/me", { headers: { Accept: "application/json", "Accept-Language": locale } });
    if (!res.ok) {
      const body = await res.json().catch(() => null);
      const error = (body as ApiErrorResponse | null)?.error;
      return { success: false, code: error?.code || "UNAUTHENTICATED", message: error?.message };
    }
    const body = (await res.json()) as { data: SuperAdmin };
    return { success: true, superAdmin: body.data };
  } catch (err: unknown) {
    return { success: false, code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." };
  }
}

export async function clientSuperAdminChangePassword(
  current_password: string,
  new_password: string,
  locale = "en"
): Promise<
  | { success: true }
  | { success: false; code: string; message?: string }
> {
  try {
    const res = await fetch("/api/super-admin/auth/change-password", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json", "Accept-Language": locale },
      body: JSON.stringify({ current_password, new_password }),
    });
    expireSessionIfUnauthorized("super-admin", res.status, "/api/super-admin/auth/change-password");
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
  expireSessionIfUnauthorized("super-admin", res.status, path);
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

export async function listSuperAdminAgenciesPage(params: Record<string, string | number | undefined> = {}) {
  return request<SuperAdminPaginated<SuperAdminAgency>>(`/api/super-admin/agencies${queryString(params)}`);
}

export async function getSuperAdminAgency(id: number) {
  const res = await request<{ data: SuperAdminAgency }>(`/api/super-admin/agencies/${id}`);
  return res.data;
}

export async function createSuperAdminAgency(payload: Record<string, unknown>) {
  const res = await request<{ data: SuperAdminAgency }>(`/api/super-admin/agencies`, {
    method: "POST",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function lockSuperAdminAgency(id: number) {
  const res = await request<{ data: SuperAdminAgency }>(`/api/super-admin/agencies/${id}/lock`, {
    method: "POST",
  });
  return res.data;
}

export async function unlockSuperAdminAgency(id: number) {
  const res = await request<{ data: SuperAdminAgency }>(`/api/super-admin/agencies/${id}/unlock`, {
    method: "POST",
  });
  return res.data;
}
