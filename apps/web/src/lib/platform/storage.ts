/**
 * Platform Console session storage — FE-040 (DEC-040)
 */

import { PLATFORM_TOKEN_STORAGE_KEY, type PlatformSession } from "./types";

const SESSION_KEY = "platform_session";

function isBrowser() {
  return typeof window !== "undefined";
}

// DEC-040: legacy SA-0 session cache (old key name) is intentionally ignored;
// we only read/write PLATFORM_SESSION_KEY. Old cache is left inert.
function clearLegacy(): void {
  // no-op: old key is never read
}

export function saveSession(session: PlatformSession): void {
  if (!isBrowser()) return;
  sessionStorage.setItem(SESSION_KEY, JSON.stringify(session));
}

export function loadSession(): PlatformSession | null {
  if (!isBrowser()) return null;
  clearLegacy();
  const raw = sessionStorage.getItem(SESSION_KEY);
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw) as Partial<PlatformSession> | null;
    const user = parsed?.platformUser as { id?: unknown; role?: unknown; permissions?: unknown } | undefined;
    // Guard against an old cached shape: require the new platform_user fields.
    if (!user || typeof user.id !== "number" || typeof user.role !== "string" || !Array.isArray(user.permissions)) {
      clearCachedSession();
      return null;
    }
    return parsed as PlatformSession;
  } catch {
    return null;
  }
}

export function clearCachedSession(): void {
  if (!isBrowser()) return;
  sessionStorage.removeItem(SESSION_KEY);
  sessionStorage.removeItem(PLATFORM_TOKEN_STORAGE_KEY);
  clearLegacy();
}

export function clearSession(): void {
  clearCachedSession();
}

export function hasSession(): boolean {
  if (!isBrowser()) return false;
  return !!sessionStorage.getItem(SESSION_KEY);
}


