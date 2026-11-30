/**
 * Super Admin session storage — FE-027
 */

import { SUPER_ADMIN_TOKEN_STORAGE_KEY, type SuperAdminSession } from "./types";

const SESSION_KEY = "super_admin_session";

function isBrowser() {
  return typeof window !== "undefined";
}

export function saveSession(session: SuperAdminSession): void {
  if (!isBrowser()) return;
  sessionStorage.setItem(SESSION_KEY, JSON.stringify(session));
}

export function loadSession(): SuperAdminSession | null {
  if (!isBrowser()) return null;
  const raw = sessionStorage.getItem(SESSION_KEY);
  if (!raw) return null;
  try {
    return JSON.parse(raw) as SuperAdminSession;
  } catch {
    return null;
  }
}

export function clearCachedSession(): void {
  if (!isBrowser()) return;
  sessionStorage.removeItem(SESSION_KEY);
  sessionStorage.removeItem(SUPER_ADMIN_TOKEN_STORAGE_KEY);
}

export function clearSession(): void {
  clearCachedSession();
}

export function hasSession(): boolean {
  if (!isBrowser()) return false;
  return !!sessionStorage.getItem(SESSION_KEY);
}
