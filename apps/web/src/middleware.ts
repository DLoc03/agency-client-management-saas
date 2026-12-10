/**
 * Middleware - FE-002, FE-003
 *
 * Responsibilities:
 *  1. next-intl locale routing (prefix all paths with /[locale])
 *  2. Internal Route Guard: Protects /dashboard using app_token.
 *  3. Client Portal Route Guard: Protects /portal using portal_token.
 *     Strict token isolation (S1 & S3) - app_token cannot access portal
 *     and portal_token cannot access internal routes.
 *  4. Platform Console Route Guard: protects /platform using platform_token.
 */

import createIntlMiddleware from "next-intl/middleware";
import { type NextRequest, NextResponse } from "next/server";
import { routing } from "./i18n/routing";
import { TOKEN_STORAGE_KEY } from "./lib/auth/types";
import { PORTAL_TOKEN_STORAGE_KEY } from "./lib/portal-auth/types";
import { PLATFORM_TOKEN_STORAGE_KEY } from "./lib/platform/types";

const intlMiddleware = createIntlMiddleware(routing);

/** Internal app paths */
const INTERNAL_PROTECTED_PATHS = [
  "/dashboard",
  "/projects",
  "/team",
  "/clients",
  "/leads",
  "/invoices",
  "/finance",
  "/notifications",
];
const INTERNAL_AUTH_ONLY_PATHS = ["/login"];

/** Client portal paths */
const PORTAL_AUTH_ONLY_PATHS = [
  "/portal/login",
  "/portal/forgot-password",
  "/portal/reset-password",
];
const PORTAL_PUBLIC_PATHS = ["/portal/accept-invitation"];

/** Platform Console paths */
const PLATFORM_AUTH_ONLY_PATHS = ["/platform/login"];

export default function middleware(request: NextRequest) {
  const { pathname } = request.nextUrl;

  // Strip locale prefix to get the bare path for guard checks
  // e.g. /vi/dashboard -> /dashboard, /en/portal/login -> /portal/login
  const locales = routing.locales as readonly string[];
  const pathnameWithoutLocale = locales.reduce(
    (p, loc) =>
      p.startsWith(`/${loc}/`)
        ? p.slice(loc.length + 1)
        : p.startsWith(`/${loc}`) && p.length === loc.length + 1
        ? "/"
        : p,
    pathname
  );

  // 1. Internal App Route Guard
  const internalToken = request.cookies.get(TOKEN_STORAGE_KEY);
  const isInternalAuthenticated = !!internalToken?.value;

  const isInternalProtected = INTERNAL_PROTECTED_PATHS.some(
    (p) =>
      pathnameWithoutLocale === p || pathnameWithoutLocale.startsWith(p + "/")
  );
  if (isInternalProtected && !isInternalAuthenticated) {
    const loginUrl = new URL(request.url);
    loginUrl.pathname = pathname.replace(pathnameWithoutLocale, "/login");
    return NextResponse.redirect(loginUrl);
  }

  const isInternalAuthOnly = INTERNAL_AUTH_ONLY_PATHS.some(
    (p) => pathnameWithoutLocale === p
  );
  if (isInternalAuthOnly && isInternalAuthenticated) {
    const dashUrl = new URL(request.url);
    dashUrl.pathname = pathname.replace(pathnameWithoutLocale, "/dashboard");
    return NextResponse.redirect(dashUrl);
  }

  // 2. Client Portal Route Guard
  const portalToken = request.cookies.get(PORTAL_TOKEN_STORAGE_KEY);
  const isPortalAuthenticated = !!portalToken?.value;

  // Protected portal routes: /portal and sub-paths, EXCEPT /portal/login, /portal/forgot-password, /portal/reset-password
  const isPortalAuthOnly = PORTAL_AUTH_ONLY_PATHS.some(
    (p) => pathnameWithoutLocale === p
  );
  const isPortalPublic = PORTAL_PUBLIC_PATHS.some(
    (p) => pathnameWithoutLocale === p
  );
  const isPortalPath =
    pathnameWithoutLocale === "/portal" ||
    pathnameWithoutLocale.startsWith("/portal/");
  // FE-034: the Portal root (/portal) is public (landing page for guests,
  // overview for authenticated sessions); only sub-paths are protected.
  const isPortalProtected =
    isPortalPath && pathnameWithoutLocale !== "/portal";

  if (isPortalProtected && !isPortalAuthOnly && !isPortalPublic && !isPortalAuthenticated) {
    const portalLoginUrl = new URL(request.url);
    portalLoginUrl.pathname = pathname.replace(
      pathnameWithoutLocale,
      "/portal/login"
    );
    return NextResponse.redirect(portalLoginUrl);
  }

  if (isPortalAuthOnly && !isPortalPublic && isPortalAuthenticated) {
    const portalHomeUrl = new URL(request.url);
    portalHomeUrl.pathname = pathname.replace(
      pathnameWithoutLocale,
      "/portal"
    );
    return NextResponse.redirect(portalHomeUrl);
  }

  // 3. Platform Console Route Guard
  const platformToken = request.cookies.get(PLATFORM_TOKEN_STORAGE_KEY);
  const isPlatformAuthenticated = !!platformToken?.value;

  const isPlatformAuthOnly = PLATFORM_AUTH_ONLY_PATHS.some(
    (p) => pathnameWithoutLocale === p
  );
  const isPlatformPath =
    pathnameWithoutLocale === "/platform" ||
    pathnameWithoutLocale.startsWith("/platform/");

  if (isPlatformPath && !isPlatformAuthOnly && !isPlatformAuthenticated) {
    const url = new URL(request.url);
    url.pathname = pathname.replace(pathnameWithoutLocale, "/platform/login");
    return NextResponse.redirect(url);
  }
  if ((isPlatformAuthOnly || pathnameWithoutLocale === "/platform") && isPlatformAuthenticated) {
    const url = new URL(request.url);
    url.pathname = pathname.replace(pathnameWithoutLocale, "/platform/agencies");
    return NextResponse.redirect(url);
  }

  // 4. Delegate to next-intl for locale routing
  return intlMiddleware(request);
}

export const config = {
  // Run on all paths except API routes, Next internals and static files.
  matcher: ["/((?!api|_next|_vercel|.*\\..*).*)", "/"],
};
