/**
 * Client Portal Auth Context — FE-003, real-API wiring FE-013
 * Provides { session, login, logout, forgotPassword, resetPassword, isLoading }
 *
 * All calls go through the BFF (/api/portal/auth/*); the Sanctum token
 * lives in the httpOnly portal_token cookie and is never seen by this
 * code. The session holds identity only (client + agency).
 */

"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from "react";
import { useLocale } from "next-intl";
import { useRouter, usePathname } from "@/i18n/routing";
import { useSearchParams } from "next/navigation";
import type {
  PortalAuthSession,
  PortalBackendInvitationOnly,
  PortalForgotPasswordRequest,
  PortalLoginRequest,
  PortalLoginResult,
  PortalMeResponse,
  PortalResetPasswordRequest,
  PortalResetResult,
} from "./types";
import {
  mergeProfileUpdate,
  updateProfileName as updateProfileNameRequest,
  type PortalProfilePatchResult,
} from "./profile";
import { switchPortalAgency } from "./memberships";
import { isPortalAuthPath } from "@/lib/auth/login-nav";
import { subscribeSessionExpired } from "@/lib/auth/session-expired";

interface PortalAuthContextValue {
  session: PortalAuthSession | null;
  login: (req: PortalLoginRequest) => Promise<PortalLoginResult>;
  logout: () => Promise<void>;
  forgotPassword: (
    req: PortalForgotPasswordRequest
  ) => Promise<{ success: boolean; message: string }>;
  resetPassword: (req: PortalResetPasswordRequest) => Promise<PortalResetResult>;
  /** Update the identity display name; refreshes session state from the response. */
  updateProfileName: (name: string) => Promise<PortalProfilePatchResult>;
  /**
   * FE-038: switch the session to another client membership of the
   * same identity (agency switcher in the Portal header). Resolves
   * true on success; the caller reloads so agency-scoped page data is
   * refetched under the new membership.
   */
  switchAgency: (membershipId: number) => Promise<boolean>;
  /** FE-052: bump after avatar upload/remove so header/account images refetch. */
  avatarVersion: number;
  setAvatarPresent: (present: boolean) => void;
  isLoading: boolean;
}

const PortalAuthContext = createContext<PortalAuthContextValue | null>(null);

// FIX-064: Portal pages reachable without a session (locale-less
// pathnames, as returned by next-intl's usePathname).
const PORTAL_AUTH_PATHS = [
  "/portal/login",
  "/portal/forgot-password",
  "/portal/reset-password",
  "/portal/accept-invitation",
];

async function readErrorCode(res: Response): Promise<string> {
  const body = await res.json().catch(() => null);
  return body?.error?.code || "REQUEST_FAILED";
}

async function readMessage(res: Response): Promise<string> {
  const body = await res.json().catch(() => null);
  return body?.data?.message || body?.message || "";
}

export function PortalAuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<PortalAuthSession | null>(null);
  const [avatarVersion, setAvatarVersion] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  // FE-025: apply the account's stored locale on session start.
  const applyStoredLocale = useCallback((userLocale: string | undefined) => {
    if (!userLocale) return;
    // FIX-063: never fire the locale replace from a Portal auth page.
    // login() calls this BEFORE the form navigates, so the replace
    // still targets /portal/login itself and races the form's own
    // replace — which already carries the stored locale (FIX-049).
    // When the auth-page replace wins, the [locale] subtree remounts
    // and discards the form's pending navigation, stranding the user
    // on the login form in the other language despite holding a valid
    // session cookie (the "submit twice" bug). The bootstrap on
    // in-app Portal pages still applies the stored locale.
    if (isPortalAuthPath(pathname)) return;
    if (userLocale !== locale) {
      const qs = searchParams.toString();
      const target = qs ? `${pathname}?${qs}` : pathname;
      router.replace(target, { locale: userLocale as "en" | "vi" });
    }
  }, [locale, pathname, searchParams, router]);

  // The bootstrap effect below must run once on mount only. It reads the
  // latest applyStoredLocale through a ref: the callback's identity changes
  // on every navigation (pathname/searchParams deps), so depending on it
  // directly would refetch the session profile on every route change.
  const applyStoredLocaleRef = useRef(applyStoredLocale);
  applyStoredLocaleRef.current = applyStoredLocale;

  // Bootstrap the session from the httpOnly cookie via the BFF.
  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const res = await fetch("/api/portal/auth/me", {
          headers: { Accept: "application/json" },
        });
        if (!cancelled && res.ok) {
          const body = (await res.json()) as PortalMeResponse;
          setSession({
            client: body.data.client,
            agency: body.data.agency,
            membership: body.data.membership ?? null,
          });
          applyStoredLocaleRef.current(body.data.client.locale);
        }
      } catch {
        // No session — the route guards handle redirection.
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, []);

  const login = useCallback(
    async (req: PortalLoginRequest): Promise<PortalLoginResult> => {
      try {
        const res = await fetch("/api/portal/auth/login", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
          },
          body: JSON.stringify(req),
        });
        if (!res.ok) {
          return { success: false, code: await readErrorCode(res) };
        }
        const body = (await res.json()) as
          | PortalMeResponse
          | { data: PortalBackendInvitationOnly };
        if ("invitation_only" in body.data) {
          // FIX-024: no Portal session exists yet — the BFF parked the
          // invitation-scoped token in its cookie; the form navigates
          // back to the accept page (or shows the pending notice).
          return {
            success: true,
            invitationOnly: true,
            invitation: body.data.invitation,
          };
        }
        const newSession: PortalAuthSession = {
          client: body.data.client,
          agency: body.data.agency,
          membership: body.data.membership ?? null,
        };
        setSession(newSession);
        applyStoredLocale(body.data.client.locale);
        return { success: true, session: newSession };
      } catch {
        return { success: false, code: "NETWORK_ERROR" };
      }
    },
    [applyStoredLocale]
  );

  const logout = useCallback(async () => {
    // Await the BFF logout so the portal_token cookie is actually cleared
    // before the caller navigates: the middleware redirects /portal/login
    // back to /portal while the cookie still exists, which stranded the
    // user on a blank page until reload (acceptance round 3, item P6).
    try {
      await fetch("/api/portal/auth/logout", { method: "POST" });
    } catch {
      // Best effort — the local session ends regardless.
    }
    setSession(null);
  }, []);

  // FIX-064: dead-session recovery at the provider level. When the
  // bootstrap ends without a session while the user stands on a
  // protected Portal page, send them to the login page — the staff
  // surface gets the same result from its per-page guards, and the
  // Portal invoices page has no guard of its own. The BFF proxy
  // clears the dead portal_token cookie when the bootstrap /me
  // answers 401; we ALSO await logout() (BFF logout, idempotent)
  // before navigating so middleware no longer bounces /portal/login
  // back to public /portal via `isPortalAuthOnly && isPortalAuthenticated`
  // — previously the now-removed /portal page-level guard was the
  // backstop for that bounce (FIX-064 preserved by FIX-072; /portal
  // root itself stays public). Auth pages are exempt — a signed-out
  // visitor must be able to stay on them. (The auth-path list mirrors
  // FIX-063's isPortalAuthPath; dedup when both land.)
  useEffect(() => {
    if (isLoading || session) return;
    const onAuthPage = PORTAL_AUTH_PATHS.some(
      (base) => pathname === base || pathname.startsWith(`${base}/`)
    );
    if (onAuthPage) return;
    // FE-034: the Portal landing page at /portal is public — do not
    // bounce a session-less visitor to login from the root path.
    if (pathname === "/portal" || pathname === "/portal/") return;
    void (async () => {
      await logout();
      // Full reload: middleware must read the portal_token cookie
      // already cleared by the BFF logout — an in-app replace can
      // race `isPortalAuthOnly && isPortalAuthenticated` bouncing
      // /portal/login back to public /portal (FIX-064 preserved).
      window.location.replace(`/${locale}/portal/login`);
    })();
  }, [isLoading, session, pathname, router, logout, locale]);

  // FIX-069: dead-session recovery for 401s that arrive AFTER the
  // bootstrap — e.g. the token was revoked because the client changed
  // their password in another browser, and a page fetch (invoices,
  // project detail) now answers 401. The fetch sites report the 401
  // via lib/auth/session-expired; here we end the local session
  // (logout also clears the httpOnly cookie through the BFF), and the
  // FIX-064 guard above routes to /portal/login. Without this, the
  // provider kept the stale session and the page rendered its
  // load-error banner over the shell — the acceptance defect.
  const sessionRef = useRef(session);
  sessionRef.current = session;
  useEffect(() => {
    return subscribeSessionExpired("portal", () => {
      if (!sessionRef.current) return;
      void logout();
    });
  }, [logout]);

  const forgotPassword = useCallback(
    async (req: PortalForgotPasswordRequest) => {
      try {
        const res = await fetch("/api/portal/auth/forgot-password", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
          },
          body: JSON.stringify(req),
        });
        return { success: res.ok, message: await readMessage(res) };
      } catch {
        return { success: false, message: "" };
      }
    },
    []
  );

  const resetPassword = useCallback(
    async (req: PortalResetPasswordRequest): Promise<PortalResetResult> => {
      try {
        const res = await fetch("/api/portal/auth/reset-password", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
          },
          body: JSON.stringify(req),
        });
        if (!res.ok) {
          return { success: false, code: await readErrorCode(res) };
        }
        return { success: true, message: await readMessage(res) };
      } catch {
        return { success: false, code: "NETWORK_ERROR" };
      }
    },
    []
  );

  // FE-031: update display name through the shared profile BFF, then
  // refresh session state from the PATCH response (no second call).
  const updateProfileName = useCallback(
    async (name: string): Promise<PortalProfilePatchResult> => {
      const result = await updateProfileNameRequest(name);
      if (result.success) {
        setSession((prev) =>
          prev
            ? {
                ...prev,
                client: mergeProfileUpdate(prev.client, result.data),
                membership: result.data.membership ?? prev.membership ?? null,
              }
            : prev
        );
      }
      return result;
    },
    []
  );

  // FE-038: agency switch through the Portal BFF (the BFF rotates the
  // portal_token cookie). On success the caller reloads the page, so
  // the bootstrap refetches /me and every agency-scoped section under
  // the new membership; this helper only performs the switch call.
  const switchAgency = useCallback(
    async (membershipId: number): Promise<boolean> => {
      const result = await switchPortalAgency(membershipId, locale);
      return result.success;
    },
    [locale]
  );

  const setAvatarPresent = useCallback((present: boolean) => {
    setSession((prev) =>
      prev ? { ...prev, client: { ...prev.client, has_avatar: present } } : prev
    );
    setAvatarVersion((v) => v + 1);
  }, []);

  return (
    <PortalAuthContext.Provider
      value={{
        session,
        login,
        logout,
        forgotPassword,
        resetPassword,
        updateProfileName,
        switchAgency,
        avatarVersion,
        setAvatarPresent,
        isLoading,
      }}
    >
      {children}
    </PortalAuthContext.Provider>
  );
}

export function usePortalAuth(): PortalAuthContextValue {
  const ctx = useContext(PortalAuthContext);
  if (!ctx) {
    throw new Error(
      "usePortalAuth must be used inside a <PortalAuthProvider>"
    );
  }
  return ctx;
}
