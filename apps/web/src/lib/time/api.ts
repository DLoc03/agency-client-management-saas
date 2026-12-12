import type { TimeEntry, TimeEntryPage, TimeEntryPayload } from "./types";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(path, {
    ...init,
    headers: {
      Accept: "application/json",
      ...(init?.body ? { "Content-Type": "application/json" } : {}),
      ...(init?.headers || {}),
    },
  });
  expireSessionIfUnauthorized("staff", res.status, path);
  const body = await res.json().catch(() => null);
  if (!res.ok) {
    const msg = body?.error?.message || `Request failed (${res.status})`;
    const err = new Error(msg) as Error & {
      code?: string;
      status?: number;
      field?: string;
    };
    err.code = body?.error?.code;
    err.status = res.status;
    err.field = body?.error?.details?.field;
    throw err;
  }
  return body as T;
}

export async function listTimeEntriesPage(
  params: Record<string, string | number | boolean | undefined> = {}
): Promise<TimeEntryPage> {
  const qs = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== "" && v !== null) qs.set(k, String(v));
  });
  const q = qs.toString();
  return request<TimeEntryPage>(`/api/time-entries${q ? `?${q}` : ""}`);
}

export async function createTimeEntry(payload: TimeEntryPayload) {
  const res = await request<{ data: TimeEntry }>("/api/time-entries", {
    method: "POST",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function updateTimeEntry(id: number, payload: Partial<TimeEntryPayload>) {
  const res = await request<{ data: TimeEntry }>(`/api/time-entries/${id}`, {
    method: "PATCH",
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function deleteTimeEntry(id: number) {
  await request(`/api/time-entries/${id}`, { method: "DELETE" });
}

/** "2h 30m" / "45m" / "2h" — exact minutes, no rounding (DEC-041). */
export function formatMinutes(total: number): string {
  const sign = total < 0 ? "-" : "";
  const abs = Math.abs(Math.round(total));
  const h = Math.floor(abs / 60);
  const m = abs % 60;
  if (h === 0) return `${sign}${m}m`;
  if (m === 0) return `${sign}${h}h`;
  return `${sign}${h}h ${m}m`;
}
