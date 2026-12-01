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
import type { SuperAdminSession } from "./types";
import {
  clientSuperAdminGetMe,
  clientSuperAdminLogin,
  clientSuperAdminLogout,
} from "./api";
import { clearSession, loadSession, saveSession } from "./storage";
import { subscribeSessionExpired } from "@/lib/auth/session-expired";

interface SuperAdminAuthContextValue {
  session: SuperAdminSession | null;
  login: (req: { email: string; password: string }) => Promise<
    | { success: true; session: SuperAdminSession }
    | { success: false; code: string; message?: string; details?: Record<string, string[]> | null }
  >;
  logout: () => Promise<void>;
  isLoading: boolean;
}

const SuperAdminAuthContext = createContext<SuperAdminAuthContextValue | null>(null);

export function SuperAdminAuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<SuperAdminSession | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  const applyStoredLocale = useCallback((userLocale: string | undefined) => {
    // Super Admins have no stored locale; no-op.
  }, []);

  const applyStoredLocaleRef = useRef(applyStoredLocale);
  applyStoredLocaleRef.current = applyStoredLocale;

  useEffect(() => {
    let cancelled = false;
    (async () => {
      const cached = loadSession();
      if (cached && !cancelled) setSession(cached);
      try {
        const res = await clientSuperAdminGetMe(locale);
        if (cancelled) return;
        if (res.success) {
          const newSession: SuperAdminSession = { superAdmin: res.superAdmin };
          setSession(newSession);
          saveSession(newSession);
        } else if (cached) {
          clearSession();
          setSession(null);
        }
      } catch {
        // ignore
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [locale]);

  // FIX-064: dead-session recovery at the provider level — the Super
  // Admin pages have no session guard of their own, so without this a
  // dead super_admin_token cookie strands the user on a perpetual
  // skeleton: the middleware keeps treating the dead cookie as
  // authenticated and bounces /super-admin/login back to the agencies
  // page. The BFF proxy clears the dead cookie when the bootstrap /me
  // answers 401, so by the time this fires the navigation to the
  // login page passes the middleware.
  useEffect(() => {
    if (isLoading || session) return;
    if (pathname === "/super-admin/login") return;
    router.replace("/super-admin/login");
  }, [isLoading, session, pathname, router]);

  const login = useCallback(
    async (req: { email: string; password: string }) => {
      const result = await clientSuperAdminLogin(req, locale);
      if (!result.success) return result;
      setSession(result.session);
      saveSession(result.session);
      return result;
    },
    [locale]
  );

  const logout = useCallback(async () => {
    await clientSuperAdminLogout();
    clearSession();
    setSession(null);
  }, []);

  // FIX-069: dead-session recovery for 401s that arrive AFTER the
  // bootstrap (token revoked/expired while the console is open). The
  // SA api client reports the 401 via lib/auth/session-expired; here
  // we end the local session, and the FIX-064 guard above routes to
  // /super-admin/login. The BFF proxy already cleared the dead
  // super_admin_token cookie on that 401.
  const sessionRef = useRef(session);
  sessionRef.current = session;
  useEffect(() => {
    return subscribeSessionExpired("super-admin", () => {
      if (!sessionRef.current) return;
      void logout();
    });
  }, [logout]);

  return (
    <SuperAdminAuthContext.Provider value={{ session, login, logout, isLoading }}>
      {children}
    </SuperAdminAuthContext.Provider>
  );
}

export function useSuperAdminAuth(): SuperAdminAuthContextValue {
  const ctx = useContext(SuperAdminAuthContext);
  if (!ctx) throw new Error("useSuperAdminAuth must be used inside <SuperAdminAuthProvider>");
  return ctx;
}
