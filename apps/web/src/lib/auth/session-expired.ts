/**
 * FIX-069: session-expiry signal bus.
 *
 * FIX-064 covered the reload path (bootstrap /me 401 → BFF clears the
 * dead cookie → provider sends the user to login). The remaining hole:
 * a token that dies WHILE the app is open (revoked because the user
 * changed their password in another browser) surfaces as a 401 on an
 * ordinary page data fetch. The provider still holds the cached
 * session, so the page just rendered the raw API error ("Unauthenticated.")
 * or a load-failure banner over the stale shell.
 *
 * This module is the meeting point: every client fetch helper reports
 * a 401 for its own surface here, and the surface's auth provider
 * subscribes and performs the dead-session recovery (clear the cached
 * session, route to that surface's login page). The BFF proxies clear
 * the httpOnly cookie on the same 401 (staff proxy since FIX-069,
 * portal/SA proxies since FIX-064), so the middleware lets the login
 * page render instead of bouncing back.
 */

export type AuthSurface = "staff" | "portal" | "super-admin";

type Handler = () => void;

const handlers: Record<AuthSurface, Set<Handler>> = {
  staff: new Set(),
  portal: new Set(),
  "super-admin": new Set(),
};

/** Subscribe to a surface's session-expired signal. Returns an unsubscribe fn. */
export function subscribeSessionExpired(
  surface: AuthSurface,
  handler: Handler
): () => void {
  handlers[surface].add(handler);
  return () => {
    handlers[surface].delete(handler);
  };
}

/** Fire a surface's session-expired signal (all subscribers run). */
export function notifySessionExpired(surface: AuthSurface): void {
  handlers[surface].forEach((handler) => {
    try {
      handler();
    } catch {
      // One bad subscriber must not block the others.
    }
  });
}

/**
 * Paths whose 401 does NOT mean "the session died":
 * - the login endpoints themselves (bad credentials are a form error),
 * - staff agency selection (the selection token is not a session),
 * - the invitation preview/accept endpoints (their 401 concerns the
 *   invitation-scoped token, FIX-024 — a signed-in user previewing an
 *   expired invitation must not lose their real session).
 */
const EXCLUDED_PATHS: Record<AuthSurface, string[]> = {
  staff: [
    "/api/auth/login",
    "/api/auth/select-agency",
    "/api/invitations/preview",
    "/api/invitations/accept",
  ],
  portal: [
    "/api/portal/auth/login",
    "/api/portal/auth/forgot-password",
    "/api/portal/auth/reset-password",
    "/api/portal/invitations/preview",
    "/api/portal/invitations/accept",
  ],
  "super-admin": ["/api/super-admin/auth/login"],
};

/** The BFF path prefix that belongs to a surface (strict isolation). */
function surfaceOwnsPath(surface: AuthSurface, path: string): boolean {
  switch (surface) {
    case "portal":
      return path.startsWith("/api/portal/");
    case "super-admin":
      return path.startsWith("/api/super-admin/");
    case "staff":
      // Everything under /api/ that is not another surface's namespace.
      return (
        path.startsWith("/api/") &&
        !path.startsWith("/api/portal/") &&
        !path.startsWith("/api/super-admin/")
      );
  }
}

/**
 * Decide whether an HTTP response should expire the surface's session:
 * only a 401, only on the surface's own BFF namespace, and never for
 * the auth-flow paths listed above. 403/422/etc. never expire a
 * session — a forbidden or invalid request is not a dead token.
 */
export function shouldExpireSession(
  surface: AuthSurface,
  status: number,
  path: string
): boolean {
  if (status !== 401) return false;
  if (!surfaceOwnsPath(surface, path)) return false;
  return !EXCLUDED_PATHS[surface].some((excluded) =>
    path.startsWith(excluded)
  );
}

/**
 * Convenience for fetch call sites: report the response and fire the
 * surface's signal when it means the session died.
 */
export function expireSessionIfUnauthorized(
  surface: AuthSurface,
  status: number,
  path: string
): void {
  if (shouldExpireSession(surface, status, path)) {
    notifySessionExpired(surface);
  }
}
