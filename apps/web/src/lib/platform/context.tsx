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
import type { PlatformSession } from "./types";
import {
  clientPlatformGetMe,
  clientPlatformLogin,
  clientPlatformLogout,
} from "./api";
import { clearSession, loadSession, saveSession } from "./storage";
import { subscribeSessionExpired } from "@/lib/auth/session-expired";

interface PlatformAuthContextValue {
  session: PlatformSession | null;
  login: (req: { email: string; password: string }) => Promise<
    | { success: true; session: PlatformSession }
    | { success: false; code: string; message?: string; details?: Record<string, string[]> | null }
  >;
  logout: () => Promise<void>;
  hasPermission: (permission: string) => boolean;
  /** FE-053: bump after avatar upload/remove so shell images refetch. */
  avatarVersion: number;
  setAvatarPresent: (present: boolean) => void;
  isLoading: boolean;
}

const PlatformAuthContext = createContext<PlatformAuthContextValue | null>(null);

export function PlatformAuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<PlatformSession | null>(null);
  const [avatarVersion, setAvatarVersion] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();

  useEffect(() => {
    let cancelled = false;
    (async () => {
      const cached = loadSession();
      if (cached && !cancelled) setSession(cached);
      try {
        const res = await clientPlatformGetMe(locale);
        if (cancelled) return;
        if (res.success) {
          const newSession: PlatformSession = { platformUser: res.platformUser };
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

  // FIX-064: dead-session recovery at the provider level. The BFF proxy
  // clears the dead cookie when bootstrap /me answers 401, so by the
  // time this fires the navigation to the login page passes the middleware.
  useEffect(() => {
    if (isLoading || session) return;
    if (pathname === "/platform/login") return;
    router.replace("/platform/login");
  }, [isLoading, session, pathname, router]);

  const login = useCallback(
    async (req: { email: string; password: string }) => {
      const result = await clientPlatformLogin(req, locale);
      if (!result.success) return result;
      setSession(result.session);
      saveSession(result.session);
      return result;
    },
    [locale]
  );

  const logout = useCallback(async () => {
    await clientPlatformLogout();
    clearSession();
    setSession(null);
  }, []);

  // FIX-069: dead-session recovery for 401s that arrive AFTER bootstrap.
  const sessionRef = useRef(session);
  sessionRef.current = session;
  useEffect(() => {
    return subscribeSessionExpired("platform", () => {
      if (!sessionRef.current) return;
      void logout();
    });
  }, [logout]);

  const setAvatarPresent = useCallback((present: boolean) => {
    setAvatarVersion((v) => v + 1);
    setSession((prev) => {
      if (!prev) return prev;
      const next: PlatformSession = {
        platformUser: { ...prev.platformUser, has_avatar: present },
      };
      saveSession(next);
      return next;
    });
  }, []);

  const hasPermission = useCallback(
    (permission: string) => {
      return session?.platformUser.permissions.includes(permission) ?? false;
    },
    [session]
  );

  return (
    <PlatformAuthContext.Provider
      value={{ session, login, logout, hasPermission, avatarVersion, setAvatarPresent, isLoading }}
    >
      {children}
    </PlatformAuthContext.Provider>
  );
}

export function usePlatformAuth(): PlatformAuthContextValue {
  const ctx = useContext(PlatformAuthContext);
  if (!ctx) throw new Error("usePlatformAuth must be used inside <PlatformAuthProvider>");
  return ctx;
}
