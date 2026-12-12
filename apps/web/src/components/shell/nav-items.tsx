"use client";

import { useTranslations } from "next-intl";

export type NavGroup = "overview" | "management" | "finance";

export type NavItem = {
  key: string;
  href: string;
  icon: string;
  /** Sidebar group label (DEC-038 §17); items render grouped in array order. */
  group: NavGroup;
  disabled?: boolean;
};

/**
 * Navigation for the internal app shell (Classic Sidebar, DEC-013).
 * Only routes that actually exist are enabled; upcoming modules are shown
 * as disabled placeholders so the shell stays stable as features land.
 */
export function useNavItems(): NavItem[] {
  const t = useTranslations("Shell.nav");
  return [
    { key: "dashboard", href: "/dashboard", icon: "layout-dashboard", group: "overview" },
    { key: "leads", href: "/leads", icon: "users", group: "management" },
    { key: "clients", href: "/clients", icon: "building-2", group: "management" },
    { key: "projects", href: "/projects", icon: "folder-kanban", group: "management" },
    { key: "team", href: "/team/teams", icon: "users", group: "management" },
    { key: "tasks", href: "/tasks", icon: "check-square", group: "management", disabled: true },
    { key: "time", href: "/time", icon: "clock", group: "management" },
    { key: "invoices", href: "/invoices", icon: "receipt", group: "finance" },
    { key: "reports", href: "/reports", icon: "chart-bar", group: "finance" },
  ];
}