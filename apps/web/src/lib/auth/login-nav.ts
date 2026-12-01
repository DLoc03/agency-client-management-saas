/**
 * FIX-049: build next-intl navigation options for post-login redirects.
 * When the account's stored locale is known, carry it so the form's
 * replace doesn't lose to a locale-less replace / pre-login route locale.
 */
export function loginNavOptions(
  locale: "en" | "vi" | undefined
): { locale: "en" | "vi" } | undefined {
  return locale ? { locale } : undefined;
}

/**
 * FIX-063: auth-page path predicates (locale-less pathnames, as returned
 * by next-intl's usePathname). The auth contexts must never fire their
 * stored-locale replace while standing on one of these pages: during
 * login() / selectAgency() the replace still targets the auth page
 * itself and races the form's own post-login navigation (which already
 * carries the stored locale via loginNavOptions), stranding the user
 * on the login form in the other language — the "submit twice" bug.
 */
const STAFF_AUTH_PATHS = ["/login", "/select-agency", "/accept-invitation"];
const PORTAL_AUTH_PATHS = [
  "/portal/login",
  "/portal/forgot-password",
  "/portal/reset-password",
  "/portal/accept-invitation",
];

function matchesAny(pathname: string, bases: string[]): boolean {
  return bases.some(
    (base) => pathname === base || pathname.startsWith(`${base}/`)
  );
}

export function isStaffAuthPath(pathname: string): boolean {
  return matchesAny(pathname, STAFF_AUTH_PATHS);
}

export function isPortalAuthPath(pathname: string): boolean {
  return matchesAny(pathname, PORTAL_AUTH_PATHS);
}