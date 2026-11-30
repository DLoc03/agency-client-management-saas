"use client";

import { Link, usePathname } from "@/i18n/routing";
import { useTranslations } from "next-intl";

export function PortalNav() {
  const t = useTranslations("Portal");
  const pathname = usePathname() || "";
  const isOverview = pathname === "/portal" || pathname === "/portal/";
  const isInvoices = pathname === "/portal/invoices" || pathname.startsWith("/portal/invoices/");
  const isAccount = pathname === "/portal/account" || pathname.startsWith("/portal/account/");

  const base =
    "rounded-full px-3 py-1.5 text-sm font-medium transition-colors";
  const active = "bg-emerald-100 text-emerald-800";
  const inactive = "text-slate-600 hover:bg-emerald-50 hover:text-emerald-700";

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
      <Link
        href="/portal/account"
        className={`${base} ${isAccount ? active : inactive}`}
      >
        {t("nav.account")}
      </Link>
    </nav>
  );
}
