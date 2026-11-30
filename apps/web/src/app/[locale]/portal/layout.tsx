/**
 * Client Portal Layout — FE-003
 * Distinct layout from internal agency app:
 * - Dedicated Portal branding (Client Portal)
 * - PortalAuthProvider context
 * - Language switcher
 */

import { LocaleSwitcher } from "@/components/auth/LocaleSwitcher";
import { PortalAuthProvider } from "@/lib/portal-auth";
import { Logo } from "@/components/shell/Logo";
import { PortalNav } from "@/components/portal/PortalNav";
import { useTranslations } from "next-intl";
import type { ReactNode } from "react";

export default function PortalLayout({ children }: { children: ReactNode }) {
  const t = useTranslations("Portal");

  return (
    <PortalAuthProvider>
      <div className="portal-backdrop flex min-h-screen flex-col text-slate-900">
        {/* Portal-specific top navigation bar */}
        <header className="border-b border-emerald-100/80 bg-white/70 backdrop-blur-xl">
          <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-8">
            <div className="flex min-w-0 items-center gap-3">
              <Logo variant="emerald" className="h-8 w-8 shrink-0" />
              <span className="truncate text-lg font-bold tracking-tight text-slate-800">
                {t("brand")}
              </span>
              <span className="hidden whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 sm:inline-block">
                Partner Access
              </span>
            </div>

            <PortalNav />

            <div className="shrink-0 [&>span]:hidden sm:[&>span]:inline">
              <LocaleSwitcher />
            </div>
          </div>
        </header>

        {/* Content */}
        <div className="flex flex-1 flex-col">{children}</div>

        {/* Portal-specific footer */}
        <footer className="border-t border-emerald-100/80 bg-white/70 py-4 text-center text-xs text-slate-500 backdrop-blur-xl">
          Brewbase — Client Portal
        </footer>
      </div>
    </PortalAuthProvider>
  );
}
