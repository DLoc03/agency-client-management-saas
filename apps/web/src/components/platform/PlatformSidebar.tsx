"use client";

import { usePathname } from "next/navigation";
import { Link, useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { usePlatformAuth } from "@/lib/platform";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { Icon } from "@/components/shell/Icon";
import { Logo } from "@/components/shell/Logo";
import { Avatar } from "@/components/ui/Avatar";

type SidebarProps = { onNavigate?: () => void };

type NavItem = {
  key: string;
  href: string;
  icon: string;
  permission?: string;
};

// System management spaces, permission-gated per role (DEC-040).
const NAV_ITEMS: NavItem[] = [
  { key: "overview", href: "/platform", icon: "layout-dashboard", permission: "platform.overview.view" },
  { key: "agencies", href: "/platform/agencies", icon: "building-2", permission: "platform.agencies.view" },
  { key: "users", href: "/platform/users", icon: "users", permission: "platform.users.view" },
  { key: "accounts", href: "/platform/accounts", icon: "shield-alert", permission: "platform.accounts.manage" },
  { key: "auditLogs", href: "/platform/audit-logs", icon: "file-text", permission: "platform.audit.view" },
];

// The operator's own account is personal, not system management
// (PO 2026-12-15): it sits in its own group above the user card.
const ACCOUNT_ITEM: NavItem = { key: "account", href: "/platform/account", icon: "user" };

function isActivePath(currentPathname: string | null, href: string): boolean {
  if (!currentPathname) return false;
  const current = currentPathname.replace(/\/+$/, "");

  if (href === "/platform") {
    return current === href || current.endsWith(href);
  }

  return current === href || current.endsWith(href) || current.includes(`${href}/`);
}

export function PlatformSidebar({ onNavigate }: SidebarProps) {
  const t = useTranslations("Platform");
  const pathname = usePathname();
  const { session, logout, hasPermission, avatarVersion } = usePlatformAuth();
  const confirm = useConfirm();
  const router = useRouter();

  const visible = NAV_ITEMS.filter((item) => !item.permission || hasPermission(item.permission));

  const handleSignOut = async () => {
    const ok = await confirm(t("account.signOutConfirmMessage"), {
      title: t("account.signOutConfirmTitle"),
      confirmLabel: t("account.signOut"),
      intent: "revoke",
      icon: "log-out",
    });
    if (!ok) return;
    await logout();
    router.replace("/platform/login");
  };

  const roleLabel = session?.platformUser.role
    ? t(`roles.${session.platformUser.role}` as never)
    : "";

  const renderItem = (item: NavItem) => {
    const active = isActivePath(pathname, item.href);
    return (
      <Link
        key={item.key}
        href={item.href}
        onClick={onNavigate}
        className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors ${
          active
            ? "bg-red-50 font-medium text-red-800"
            : "text-slate-600 hover:bg-slate-50 hover:text-slate-900"
        }`}
      >
        <Icon name={item.icon} className={`h-4 w-4 shrink-0 ${active ? "text-red-700" : "text-slate-400"}`} />
        <span className="truncate">{t(`nav.${item.key}` as never)}</span>
      </Link>
    );
  };

  return (
    <aside
      className="flex h-full w-64 shrink-0 flex-col bg-white text-slate-900 shadow-soft"
      aria-label={t("sidebarLabel")}
    >
      {/* Brand */}
      <div className="flex h-16 items-center gap-3 px-4">
        <Logo variant="red" className="h-8 w-8 shrink-0" />
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold leading-tight text-slate-900">{t("brand")}</p>
          <p className="truncate text-xs text-slate-500">{t("brandSubtitle")}</p>
        </div>
      </div>

      {/* Nav */}
      <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        <p className="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
          {t("navGroup")}
        </p>
        {visible.map((item) => renderItem(item))}
      </nav>

      {/* Personal */}
      <div className="space-y-1 px-3 pb-2">
        <p className="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
          {t("navGroupPersonal")}
        </p>
        {renderItem(ACCOUNT_ITEM)}
      </div>

      {/* User card */}
      <div className="p-3">
        <div className="flex items-center gap-3 rounded-lg bg-slate-50 px-2 py-2">
          <Avatar name={session?.platformUser.name ?? "?"} seed={session?.platformUser.id} src={session?.platformUser.has_avatar ? `/api/platform/auth/avatar?v=${avatarVersion}` : null} className="h-9 w-9 text-sm ring-2 ring-red-200" />
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-medium text-slate-900">
              {session?.platformUser.name ?? t("brand")}
            </p>
            <p className="truncate text-xs text-slate-500">
              {session?.platformUser.email ?? ""}
            </p>
            {roleLabel && (
              <p className="mt-0.5 truncate text-[11px] font-medium text-red-700">{roleLabel}</p>
            )}
          </div>
        </div>
        <button
          type="button"
          onClick={handleSignOut}
          className="mt-1 flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900"
        >
          <Icon name="log-out" className="h-4 w-4 text-slate-400" />
          {t("account.signOut")}
        </button>
      </div>
    </aside>
  );
}

