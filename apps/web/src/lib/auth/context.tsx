/**
 * Auth context — FE-004
 * Provides real authentication state with httpOnly cookie token management
 * and /api/v1/auth/me revalidation. FE-014 adds agency selection/switching.
 */

"use client";

import { useLocale } from "next-intl";
import { usePathname, useRouter } from "@/i18n/routing";
import { useSearchParams } from "next/navigation";
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
  type ReactNode,
} from "react";
import {
  clientGetMe,
  clientLogin,
  clientLogout,
  clientSelectAgency,
  clientSwitchAgency,
} from "./api";
import { isStaffAuthPath } from "./login-nav";
import { subscribeSessionExpired } from "./session-expired";
import type { AgencyMembership, AuthAgency, AuthUser } from "./types";
import {
  clearCachedSession,
  clearSelection,
  clearSession,
  loadSession,
  saveSelection,
  saveSession,
} from "./storage";
import type { AuthSession, LoginError, LoginRequest, LoginResult } from "./types";

interface AuthContextValue {
  session: AuthSession | null;
  login: (req: LoginRequest) => Promise<LoginResult>;
  selectAgency: (
    selectionToken: string,
    membershipId: number
  ) => Promise<{ session: AuthSession } | LoginError>;
  switchAgency: (membershipId: number) => Promise<LoginError | null>;
  logout: () => Promise<void>;
  updateSession: (patch: {
    user?: AuthUser;
    agency?: AuthAgency;
    membership?: AgencyMembership;
  }) => void;
  /** FE-053: bump after avatar upload/remove so shell images refetch. */
  avatarVersion: number;
  setAvatarPresent: (present: boolean) => void;
  isLoading: boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<AuthSession | null>(null);
  const [avatarVersion, setAvatarVersion] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  // FE-025: apply the account's stored locale on session start.
  // Only replace when locale actually differs; preserve pathname + query.
  const applyStoredLocale = useCallback((userLocale: string | undefined) => {
    if (!userLocale) return;
    // FIX-054: this provider is mounted by the root locale layout, so it
    // also runs on Portal and Super Admin pages. The stored staff locale
    // may only be applied on internal pages — applying it on another
    // surface makes the two providers fight over the URL locale (every
    // locale change remounts the tree and re-runs both bootstraps,
    // flipping the language back and forth forever).
    if (pathname.startsWith("/portal") || pathname.startsWith("/platform")) return;
    // FIX-063: never fire the locale replace from an auth page. login()
    // and selectAgency() call this BEFORE the form navigates, so the
    // replace still targets /login (or /select-agency) itself and races
    // the form's own replace — which already carries the stored locale
    // (FIX-049). When the auth-page replace wins, the [locale] subtree
    // remounts and discards the form's pending navigation, stranding
    // the user on the login form in the other language despite holding
    // a valid session cookie (the "submit twice" bug: the second
    // submit no-ops here because the locales then match). The session
    // bootstrap on in-app pages still applies the stored locale.
    if (isStaffAuthPath(pathname)) return;
    if (userLocale !== locale) {
      const qs = searchParams.toString();
      const target = qs ? `${pathname}?${qs}` : pathname;
      router.replace(target, { locale: userLocale as "en" | "vi" });
    }
  }, [locale, pathname, searchParams, router]);

  useEffect(() => {
    let isMounted = true;

    async function initSession() {
      const cached = loadSession();
      if (cached && isMounted) {
        setSession(cached);
      }

      const meResult = await clientGetMe(locale);
      if (!isMounted) return;

      if (meResult.success) {
        const validatedSession: AuthSession = {
          token: "httpOnly",
          user: meResult.user,
          agency: meResult.agency,
          membership: meResult.membership,
        };
        setSession(validatedSession);
        saveSession(validatedSession);
        applyStoredLocale(meResult.user.locale);
      } else if (cached) {
        clearCachedSession();
        setSession(null);
      }

      setIsLoading(false);
    }

    initSession();

    return () => {
      isMounted = false;
    };
  }, [locale]);

  const login = useCallback(
    async (req: LoginRequest): Promise<LoginResult> => {
      const result = await clientLogin(req, locale);

      if (!result.success) {
        return result;
      }

      if ("invitationOnly" in result) {
        // FIX-024: no session exists yet — the only credential is the
        // invitation cookie set by the BFF; the form navigates back to
        // the accept page (or shows the pending-invitation notice).
        clearCachedSession();
        clearSelection();
        setSession(null);
        return result;
      }

      if (result.requiresSelection) {
        clearCachedSession();
        saveSelection(result.selection);
        setSession(null);
        return result;
      }

      clearSelection();
      saveSession(result.session);
      setSession(result.session);
      applyStoredLocale(result.session.user.locale);
      return result;
    },
    [locale, applyStoredLocale]
  );

  const selectAgency = useCallback(
    async (
      selectionToken: string,
      membershipId: number
    ): Promise<{ session: AuthSession } | LoginError> => {
      const result = await clientSelectAgency(selectionToken, membershipId, locale);

      if (!result.success) {
        return { code: result.code, message: result.message, details: result.details };
      }

      clearSelection();
      saveSession(result.session);
      setSession(result.session);
      applyStoredLocale(result.session.user.locale);
      return { session: result.session };
    },
    [locale, applyStoredLocale]
  );

  const switchAgency = useCallback(
    async (membershipId: number): Promise<LoginError | null> => {
      const result = await clientSwitchAgency(membershipId, locale);

      if (!result.success) {
        return { code: result.code, message: result.message, details: result.details };
      }

      saveSession(result.session);
      setSession(result.session);
      applyStoredLocale(result.session.user.locale);
      return null;
    },
    [locale, applyStoredLocale]
  );

  const logout = useCallback(async () => {
    await clientLogout();
    clearSession();
    setSession(null);
  }, []);

  // FIX-069: dead-session recovery for 401s that arrive AFTER the
  // bootstrap — e.g. the token was revoked because the user changed
  // their password in another browser, and a page fetch (or the
  // notification poll) now answers 401. The fetch helpers report the
  // 401 via lib/auth/session-expired; here we drop the cached session
  // and route to /login. The BFF proxy cleared the dead app_token
  // cookie on that same 401, so the middleware lets the login page
  // render instead of bouncing back into the app. Without this, the
  // shell kept displaying the stale session while pages rendered the
  // raw API error ("Unauthenticated.") — the acceptance defect.
  const sessionRef = useRef(session);
  sessionRef.current = session;
  const pathnameRef = useRef(pathname);
  pathnameRef.current = pathname;
  useEffect(() => {
    return subscribeSessionExpired("staff", () => {
      if (!sessionRef.current) return;
      clearSession();
      setSession(null);
      const here = pathnameRef.current;
      // This provider also mounts on Portal/Super Admin pages (root
      // layout, FIX-054): never hijack another surface's navigation —
      // the staff session is cleared silently there, and the user is
      // routed to /login when they are on a staff page (auth pages
      // exempt: the login form must stay put).
      if (
        !here.startsWith("/portal") &&
        !here.startsWith("/platform") &&
        !isStaffAuthPath(here)
      ) {
        router.replace("/login");
      }
    });
  }, [router]);

  const updateSession = useCallback(
    (patch: { user?: AuthUser; agency?: AuthAgency; membership?: AgencyMembership }) => {
      setSession((prev) => {
        if (!prev) return prev;
        const next: AuthSession = {
          ...prev,
          user: patch.user ? { ...prev.user, ...patch.user } : prev.user,
          agency: patch.agency ?? prev.agency,
          membership: patch.membership ?? prev.membership,
        };
        saveSession(next);
        return next;
      });
    },
    []
  );

  const setAvatarPresent = useCallback((present: boolean) => {
    setAvatarVersion((v) => v + 1);
    setSession((prev) => {
      if (!prev) return prev;
      const next: AuthSession = { ...prev, user: { ...prev.user, has_avatar: present } };
      saveSession(next);
      return next;
    });
  }, []);

  return (
    <AuthContext.Provider
      value={{ session, login, selectAgency, switchAgency, logout, updateSession, avatarVersion, setAvatarPresent, isLoading }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error("useAuth must be used inside <AuthProvider>");
  }
  return ctx;
}
