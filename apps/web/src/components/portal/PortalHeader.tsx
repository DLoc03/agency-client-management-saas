"use client";

import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { Link, usePathname, useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { Logo } from "@/components/shell/Logo";
import { Icon } from "@/components/shell/Icon";
import { LocaleSwitcher } from "@/components/auth/LocaleSwitcher";
import { PortalNav } from "@/components/portal/PortalNav";
import { usePortalAuth } from "@/lib/portal-auth";
import { useConfirm } from "@/components/ui/ConfirmDialog";

function initialOf(name: string): string {
  const words = name.trim().split(/\s+/).filter(Boolean);
  const last = words[words.length - 1] ?? "?";
  return last.charAt(0).toUpperCase();
}

export function PortalHeader() {
  const t = useTranslations("Portal");
  const pathname = usePathname() || "";
  const router = useRouter();
  const { session, logout } = usePortalAuth();
  const confirm = useConfirm();

  const [dropdownOpen, setDropdownOpen] = useState(false);
  const [dropdownPos, setDropdownPos] = useState<{ right: number; top: number } | null>(null);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [mobilePos, setMobilePos] = useState<{ right: number; top: number } | null>(null);
  const avatarRootRef = useRef<HTMLDivElement>(null);
  const avatarButtonRef = useRef<HTMLButtonElement>(null);
  const dropdownRef = useRef<HTMLDivElement>(null);
  const headerRef = useRef<HTMLElement>(null);
  const mobileButtonRef = useRef<HTMLButtonElement>(null);
  const mobilePanelRef = useRef<HTMLDivElement>(null);

  const clientCompany = session?.membership?.client?.name ?? session?.client?.name ?? "";
  const agencyName = session?.agency?.name ?? session?.membership?.agency?.name ?? "";
  const userName = session?.client?.name ?? "";
  const userEmail = session?.client?.email ?? "";
  const hasContext = Boolean(clientCompany || agencyName);

  // FIX-070: the dropdown renders through a portal with fixed
  // positioning (same approach as the shared ActionMenu, FIX-020).
  // Rendered in place it was clipped: the header's backdrop-blur
  // creates a stacking context, so the dropdown's z-50 only competed
  // inside the header and the Portal glass cards (own stacking
  // contexts, later in DOM order) painted over its lower half — the
  // menu items, Sign out included, were unreachable.
  const placeDropdown = () => {
    const btn = avatarButtonRef.current;
    if (!btn) return;
    const r = btn.getBoundingClientRect();
    // w-64 = 256px; keep the menu fully inside the viewport.
    const right = Math.min(
      Math.max(8, window.innerWidth - r.right),
      Math.max(8, window.innerWidth - 256 - 8),
    );
    setDropdownPos({ right, top: r.bottom + 8 });
  };

  // Measure and position as soon as the (initially hidden) menu mounts.
  useLayoutEffect(() => {
    if (dropdownOpen) placeDropdown();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dropdownOpen]);

  // Close dropdown on outside click / Escape; follow the button on
  // scroll / resize. The menu lives in a portal, so the outside check
  // must cover both the button root and the menu element.
  useEffect(() => {
    if (!dropdownOpen) return;
    const onDoc = (e: MouseEvent) => {
      const target = e.target as Node;
      if (
        avatarRootRef.current && !avatarRootRef.current.contains(target) &&
        dropdownRef.current && !dropdownRef.current.contains(target)
      ) {
        setDropdownOpen(false);
      }
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setDropdownOpen(false);
    };
    const onMove = () => placeDropdown();
    document.addEventListener("mousedown", onDoc);
    document.addEventListener("keydown", onKey);
    window.addEventListener("scroll", onMove, true);
    window.addEventListener("resize", onMove);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      document.removeEventListener("keydown", onKey);
      window.removeEventListener("scroll", onMove, true);
      window.removeEventListener("resize", onMove);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dropdownOpen]);

  // FIX-072: the mobile panel floats above content instead of pushing it
  // down. It renders through a portal with fixed positioning (same
  // approach as the FIX-070 avatar dropdown): the header's backdrop-blur
  // would otherwise create a stacking context that lets later page
  // content paint over it. Positioned just below the header, clamped
  // inside the viewport; opening/closing never shifts page content.
  const placeMobile = () => {
    const header = headerRef.current;
    const btn = mobileButtonRef.current;
    if (!header || !btn) return;
    const hr = header.getBoundingClientRect();
    const br = btn.getBoundingClientRect();
    const width = 256; // w-64
    const right = Math.min(
      Math.max(8, window.innerWidth - br.right),
      Math.max(8, window.innerWidth - width - 8),
    );
    setMobilePos({ top: Math.max(8, hr.bottom + 8), right });
  };

  // Measure and position as soon as the (initially hidden) panel mounts.
  useLayoutEffect(() => {
    if (mobileOpen) placeMobile();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [mobileOpen]);

  // Close mobile panel on outside click / Escape; follow the header on
  // scroll / resize. The panel lives in a portal, so the outside check
  // must cover both the hamburger button and the panel element.
  useEffect(() => {
    if (!mobileOpen) return;
    const onDoc = (e: MouseEvent) => {
      const target = e.target as Node;
      if (
        mobileButtonRef.current && !mobileButtonRef.current.contains(target) &&
        mobilePanelRef.current && !mobilePanelRef.current.contains(target)
      ) {
        setMobileOpen(false);
      }
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setMobileOpen(false);
    };
    const onMove = () => placeMobile();
    document.addEventListener("mousedown", onDoc);
    document.addEventListener("keydown", onKey);
    window.addEventListener("scroll", onMove, true);
    window.addEventListener("resize", onMove);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      document.removeEventListener("keydown", onKey);
      window.removeEventListener("scroll", onMove, true);
      window.removeEventListener("resize", onMove);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [mobileOpen]);

  // Close mobile panel on route change.
  useEffect(() => {
    setMobileOpen(false);
  }, [pathname]);

  const handleSignOut = async () => {
    setDropdownOpen(false);
    const ok = await confirm(t("header.signOutConfirmMessage"), {
      title: t("header.signOutConfirmTitle"),
      confirmLabel: t("header.signOut"),
      intent: "revoke",
    });
    if (!ok) return;
    await logout();
    // FIX-072: after sign-out return to the public landing page (/portal).
    router.replace("/portal");
  };

  const isOverview = pathname === "/portal" || pathname === "/portal/";
  const isInvoices = pathname === "/portal/invoices" || pathname.startsWith("/portal/invoices/");

  const mobileItemClass = (active: boolean) =>
    `block w-full rounded-lg px-3 py-2 text-center text-sm font-medium transition-colors ${
      active ? "bg-emerald-100 text-emerald-800" : "text-slate-600 hover:bg-emerald-50 hover:text-emerald-700"
    }`;

  if (!session) {
    return (
      <header className="border-b border-emerald-100/80 bg-white/70 backdrop-blur-xl">
        <div className="border-b border-emerald-100/60 bg-emerald-50/80">
          <div className="mx-auto max-w-7xl px-4 py-1 sm:px-6 lg:px-8" />
        </div>
        <div className="relative mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-8">
          <div className="flex min-w-0 items-center gap-3">
            <Logo variant="emerald" className="h-8 w-8 shrink-0" />
            <span className="truncate text-lg font-bold tracking-tight text-slate-800">
              {t("brand")}
            </span>
            <span className="hidden whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 sm:inline-block">
              Partner Access
            </span>
          </div>
          <div className="flex shrink-0 items-center gap-2">
            <LocaleSwitcher />
            <Link
              href="/portal/login"
              className="inline-flex items-center justify-center rounded-full bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-emerald-700"
            >
              {t("landing.ctaPrimary")}
            </Link>
          </div>
        </div>
      </header>
    );
  }

  return (
    <header ref={headerRef} className="border-b border-emerald-100/80 bg-white/70 backdrop-blur-xl">
      {hasContext && (
        <div className="border-b border-emerald-100/60 bg-emerald-50/80">
          <div className="mx-auto flex min-w-0 max-w-7xl items-center gap-2 overflow-hidden px-4 py-1 text-xs font-medium text-emerald-800 sm:px-6 lg:px-8">
            {clientCompany && (
              <span className="min-w-0 truncate">{clientCompany}</span>
            )}
            {clientCompany && agencyName && (
              <span className="shrink-0 text-emerald-600" aria-hidden="true">
                •
              </span>
            )}
            {agencyName && (
              <span className="min-w-0 truncate">{agencyName}</span>
            )}
          </div>
        </div>
      )}

      <div className="relative mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-8">
        {/* Left: brand */}
        <div className="flex min-w-0 items-center gap-3">
          <Logo variant="emerald" className="h-8 w-8 shrink-0" />
          <span className="truncate text-lg font-bold tracking-tight text-slate-800">
            {t("brand")}
          </span>
          <span className="hidden whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 sm:inline-block">
            Partner Access
          </span>
        </div>

        {/* Center: pill (desktop only) */}
        <div className="hidden lg:flex absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2">
          <div className="rounded-full border border-emerald-200/60 bg-white/60 p-1 backdrop-blur">
            <PortalNav />
          </div>
        </div>

        {/* Right */}
        <div className="flex shrink-0 items-center gap-2">
          <button
            ref={mobileButtonRef}
            type="button"
            className="inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-emerald-50 hover:text-emerald-700 lg:hidden"
            aria-label={t("header.openMenu")}
            aria-expanded={mobileOpen}
            onClick={() => setMobileOpen((v) => !v)}
          >
            <Icon name="menu" className="h-5 w-5" />
          </button>

          <LocaleSwitcher />

          <div ref={avatarRootRef} className="relative">
            <button
              ref={avatarButtonRef}
              type="button"
              aria-haspopup="menu"
              aria-expanded={dropdownOpen}
              aria-label={t("header.accountMenu")}
              onClick={() => {
                if (dropdownOpen) setDropdownPos(null);
                setDropdownOpen((v) => !v);
              }}
              className="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-600 text-sm font-semibold text-white transition-colors hover:bg-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 focus-visible:ring-offset-2"
            >
              {initialOf(userName || "?")}
            </button>

            {dropdownOpen &&
              createPortal(
                <div
                  ref={dropdownRef}
                  role="menu"
                  style={
                    dropdownPos
                      ? { top: dropdownPos.top, right: dropdownPos.right }
                      : { top: 0, right: 0, visibility: "hidden" }
                  }
                  className="fixed z-50 w-64 overflow-hidden rounded-xl border border-emerald-100 bg-white shadow-lg"
                >
                <div className="flex items-center gap-3 border-b border-emerald-100/60 px-4 py-3">
                  <span
                    aria-hidden="true"
                    className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-sm font-semibold text-white"
                  >
                    {initialOf(userName || "?")}
                  </span>
                  <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-slate-900">
                      {userName}
                    </p>
                    <p className="truncate text-xs text-slate-500">{userEmail}</p>
                  </div>
                </div>
                <div className="p-1">
                  <Link
                    href="/portal/account"
                    role="menuitem"
                    onClick={() => setDropdownOpen(false)}
                    className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 transition-colors hover:bg-emerald-50 hover:text-emerald-700"
                  >
                    <Icon name="user" className="h-4 w-4 shrink-0" />
                    {t("nav.account")}
                  </Link>
                  <Link
                    href="/portal/account#change-password"
                    role="menuitem"
                    onClick={() => setDropdownOpen(false)}
                    className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 transition-colors hover:bg-emerald-50 hover:text-emerald-700"
                  >
                    <Icon name="lock" className="h-4 w-4 shrink-0" />
                    {t("header.changePassword")}
                  </Link>
                </div>
                <div className="border-t border-emerald-100/60 p-1">
                  <button
                    type="button"
                    role="menuitem"
                    onClick={handleSignOut}
                    className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-red-600 transition-colors hover:bg-red-50"
                  >
                    <Icon name="log-out" className="h-4 w-4 shrink-0" />
                    {t("header.signOut")}
                  </button>
                </div>
                </div>,
                document.body,
              )}
          </div>
        </div>
      </div>

      {/* FIX-072: floating panel below the header, never in document flow. */}
      {mobileOpen &&
        createPortal(
          <div
            ref={mobilePanelRef}
            style={
              mobilePos
                ? { top: mobilePos.top, right: mobilePos.right }
                : { top: 0, right: 0, visibility: "hidden" }
            }
            className="fixed z-50 w-64 max-w-[calc(100vw-1rem)] overflow-hidden rounded-xl border border-emerald-100 bg-white/80 shadow-lg backdrop-blur-xl lg:hidden"
          >
            <nav className="flex flex-col gap-1 p-1">
              <Link
                href="/portal"
                onClick={() => setMobileOpen(false)}
                className={mobileItemClass(isOverview)}
              >
                {t("nav.overview")}
              </Link>
              <Link
                href="/portal/invoices"
                onClick={() => setMobileOpen(false)}
                className={mobileItemClass(isInvoices)}
              >
                {t("nav.invoices")}
              </Link>
            </nav>
          </div>,
          document.body,
        )}
    </header>
  );
}
