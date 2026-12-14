"use client";

import { Link, usePathname } from "@/i18n/routing";
import { useTranslations } from "next-intl";

/**
 * PortalNav — FE-038 white-label header nav.
 * Only items with a real page are rendered (Overview, Invoices).
 * Projects / Approvals / Documents have no standalone Portal page
 * yet, so they stay hidden rather than linking nowhere — they join
 * this nav when their pages land in later redesign parts. The active
 * item is a brand-tint pill with brand-coloured text (PO mockup).
 */
export function PortalNav() {
  const t = useTranslations("Portal");
  const pathname = usePathname() || "";
  const isOverview = pathname === "/portal" || pathname === "/portal/";
  const isInvoices = pathname === "/portal/invoices" || pathname.startsWith("/portal/invoices/");

  const base =
    "rounded-full px-4 py-1.5 text-sm font-medium transition-colors";
  const active = "bg-[var(--brand-tint)] font-semibold text-[var(--brand-ink)]";
  const inactive = "text-slate-600 hover:bg-slate-100 hover:text-slate-900";

  return (
    <nav className="flex items-center gap-1">
      <Link
        href="/portal"
        className={`${base} ${isOverview ? active : inactive}`}
      >
        {t("nav.overview")}
      </Link>
      <Link
        href="/portal/invoices"
        className={`${base} ${isInvoices ? active : inactive}`}
      >
        {t("nav.invoices")}
      </Link>
    </nav>
  );
}
