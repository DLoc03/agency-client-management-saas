"use client";

import { Fragment, useEffect, useRef, useState } from "react";
import { usePathname } from "next/navigation";
import { Link, useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { useAuth } from "@/lib/auth";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { Icon } from "./Icon";
import { Avatar } from "@/components/ui/Avatar";
import { Logo } from "./Logo";
import { AgencySwitcher } from "./AgencySwitcher";
import { useNavItems } from "./nav-items";

type SidebarProps = {
  onNavigate?: () => void;
};

export function Sidebar({ onNavigate }: SidebarProps) {
  const t = useTranslations("Shell");
  const pathname = usePathname();
  const allItems = useNavItems();
  const { session, logout, avatarVersion } = useAuth();
  const items = allItems.filter(
    (item) =>
      !item.permissions ||
      item.permissions.some((permission) =>
        session?.user.permissions.includes(permission),
      ),
  );
  const confirm = useConfirm();
  const router = useRouter();
  const [menuOpen, setMenuOpen] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!menuOpen) return;
    function onClick(e: MouseEvent) {
      if (menuRef.current && !menuRef.current.contains(e.target as Node)) {
        setMenuOpen(false);
      }
    }
    document.addEventListener("mousedown", onClick);
    return () => document.removeEventListener("mousedown", onClick);
  }, [menuOpen]);

  return (
    <aside
      className="flex h-full w-64 shrink-0 flex-col bg-sidebar-background text-sidebar-foreground"
      aria-label={t("sidebarLabel")}
    >
      {/* Brand */}
      <div className="flex h-16 items-center gap-3 px-4">
        <Logo variant="violet" className="h-8 w-8 shrink-0" />
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold leading-tight">{t("brand")}</p>
          <p className="truncate text-xs text-sidebar-muted">{t("brandSubtitle")}</p>
        </div>
      </div>

      {/* Agency context switcher — FE-014 */}
      <AgencySwitcher />

      {/* Nav (scrolls internally), grouped with labels — DEC-038 §17 */}
      <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        {items.map((item, index) => {
          const active =
            pathname === item.href ||
            pathname?.endsWith(item.href) ||
            pathname?.includes(`${item.href}/`);
          const label = t(`nav.${item.key}` as never);
          const showGroup = index === 0 || items[index - 1].group !== item.group;
          const groupLabel = showGroup ? (
            <p
              className={`px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-sidebar-muted ${
                index === 0 ? "" : "pt-4"
              }`}
            >
              {t(`navGroups.${item.group}` as never)}
            </p>
          ) : null;
          if (item.disabled) {
            return (
              <Fragment key={item.key}>
                {groupLabel}
                <span
                  className="flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-sidebar-muted opacity-60 cursor-not-allowed"
                  aria-disabled="true"
                  title={t("comingSoon")}
                >
                  <Icon name={item.icon} className="h-4 w-4 shrink-0" />
                  <span className="truncate">{label}</span>
                  <span className="ml-auto rounded bg-sidebar-accent px-1.5 py-0.5 text-[10px] uppercase tracking-wide text-sidebar-muted">
                    {t("soon")}
                  </span>
                </span>
              </Fragment>
            );
          }
          return (
            <Fragment key={item.key}>
              {groupLabel}
              <Link
                href={item.href}
                onClick={onNavigate}
                className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors ${
                  active
                    ? "bg-sidebar-accent font-medium text-sidebar-accent-foreground"
                    : "text-sidebar-foreground/75 hover:bg-sidebar-accent/60 hover:text-sidebar-foreground"
                }`}
              >
                <Icon name={item.icon} className="h-4 w-4 shrink-0" />
                <span className="truncate">{label}</span>
              </Link>
            </Fragment>
          );
        })}
      </nav>

      {/* User card at the foot — DEC-038 §17 (avatar + name + email) */}
      <div className="relative p-3" ref={menuRef}>
        <button
          type="button"
          onClick={() => setMenuOpen((v) => !v)}
          className="flex w-full items-center gap-3 rounded-lg px-2 py-2 text-left transition-colors hover:bg-sidebar-accent/60"
          aria-haspopup="menu"
          aria-expanded={menuOpen}
        >
          <Avatar name={session?.user.name ?? "?"} seed={session?.user.id} src={session?.user.has_avatar ? `/api/auth/avatar?v=${avatarVersion}` : null} className="h-9 w-9 text-sm ring-2 ring-violet-200" />
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-medium text-sidebar-foreground">
              {session?.user.name ?? t("brand")}
            </p>
            <p className="truncate text-xs text-sidebar-muted">
              {session?.user.email ?? ""}
            </p>
          </div>
          <Icon name="chevron-left" className={`h-4 w-4 shrink-0 text-sidebar-muted transition-transform ${menuOpen ? "rotate-90" : "-rotate-90"}`} />
        </button>

        {menuOpen && (
          <div
            role="menu"
            className="absolute bottom-full left-3 right-3 mb-2 overflow-hidden rounded-xl bg-sidebar-background shadow-soft-lg"
          >
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setMenuOpen(false);
                router.push("/profile");
              }}
              className="flex w-full items-center px-3 py-2 text-left text-sm text-sidebar-foreground transition-colors hover:bg-sidebar-accent/60"
            >
              {t("userMenu.profile")}
            </button>
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setMenuOpen(false);
                router.push("/settings");
              }}
              className="flex w-full items-center px-3 py-2 text-left text-sm text-sidebar-foreground transition-colors hover:bg-sidebar-accent/60"
            >
              {t("userMenu.workspaceSettings")}
            </button>
            <button
              type="button"
              role="menuitem"
              onClick={async () => {
                setMenuOpen(false);
                // FIX-059: same confirmation pattern as the Portal sign-out.
                const ok = await confirm(t("userMenu.signOutConfirmMessage"), {
                  title: t("userMenu.signOutConfirmTitle"),
                  confirmLabel: t("userMenu.signOut"),
                  intent: "revoke",
                  icon: "log-out",
                });
                if (!ok) return;
                await logout();
                router.replace("/login");
              }}
              className="flex w-full items-center px-3 py-2 text-left text-sm text-sidebar-foreground transition-colors hover:bg-sidebar-accent/60"
            >
              {t("userMenu.signOut")}
            </button>
          </div>
        )}
      </div>
    </aside>
  );
}