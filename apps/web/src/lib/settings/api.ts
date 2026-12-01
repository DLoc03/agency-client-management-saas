/**
 * Workspace Settings API client — FE-029
 */

import type { AgencyPaymentDetails } from "@/lib/invoices/types";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";

export interface SettingsPaymentQr {
  present: boolean;
  url: string;
}

export interface WorkspaceSettings {
  name: string;
  slug: string;
  base_currency: string;
  timezone: string;
  payment_details: AgencyPaymentDetails;
  payment_qr: SettingsPaymentQr;
}

export interface UpdateSettingsInput {
  name: string;
  base_currency: string;
  timezone: string;
}

export const paymentQrUrl = "/api/agencies/current/payment-qr";

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(path, {
    ...init,
    headers: {
      Accept: "application/json",
      ...(init?.body && !(init.body instanceof FormData)
        ? { "Content-Type": "application/json" }
        : {}),
      ...(init?.headers || {}),
    },
  });
  expireSessionIfUnauthorized("staff", res.status, path);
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

export async function getSettings(): Promise<WorkspaceSettings> {
  const res = await request<{ data: WorkspaceSettings }>("/api/agencies/current/settings");
  return res.data;
}

export async function updateSettings(payload: UpdateSettingsInput): Promise<WorkspaceSettings> {
  const res = await request<{ data: WorkspaceSettings }>("/api/agencies/current/settings", {
    method: "PATCH",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function uploadPaymentQr(file: File): Promise<SettingsPaymentQr> {
  const fd = new FormData();
  fd.append("file", file);
  const res = await fetch("/api/agencies/current/payment-qr", {
    method: "POST",
    body: fd,
  });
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
  return (body as { data: { payment_qr: SettingsPaymentQr } }).data.payment_qr;
}

export async function deletePaymentQr(): Promise<SettingsPaymentQr> {
  const res = await request<{ data: { payment_qr: SettingsPaymentQr } }>("/api/agencies/current/payment-qr", {
    method: "DELETE",
  });
  return res.data.payment_qr;
}
