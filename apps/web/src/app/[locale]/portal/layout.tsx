/**
 * Client Portal Layout — FE-003
 * Distinct layout from internal agency app:
 * - Dedicated Portal branding (white-label per agency, FE-038)
 * - PortalAuthProvider context
 * - Language switcher
 *
 * FE-038 (Portal redesign, Part 1): the Portal scope carries the
 * design foundation for the whole surface — Inter (loaded here and
 * applied only inside .portal-scope, the Workspace keeps its own
 * stack), the flat #F6F7F9 page background (the emerald gradient
 * backdrop is gone) and the --brand / --brand-tint variables the
 * white-label header runs on.
 */

import { ConfirmDialogProvider } from "@/components/ui/ConfirmDialog";
import { PortalAuthProvider } from "@/lib/portal-auth";
import { PortalHeader } from "@/components/portal/PortalHeader";
import { PortalBrandVars } from "@/components/portal/PortalBrandVars";
import { getTranslations } from "next-intl/server";
import { Inter } from "next/font/google";
import type { Metadata } from "next";
import type { ReactNode } from "react";

// FIX-067: Portal surface favicon — emerald #0E7C66 (the Portal default
// brand colour), overriding the root layout's staff violet.
export const metadata: Metadata = {
  icons: { icon: "/favicon-emerald.svg" },
};

const inter = Inter({
  subsets: ["latin", "vietnamese"],
  variable: "--font-portal",
  display: "swap",
});

export default async function PortalLayout({ children }: { children: ReactNode }) {
  const t = await getTranslations("Portal");

  return (
    <PortalAuthProvider>
      <ConfirmDialogProvider>
        <div
          className={`portal-scope ${inter.variable} flex min-h-screen flex-col bg-[#F6F7F9] text-slate-900`}
        >
          {/* BE-021: override --brand* from the viewed agency's
              brand colour when it has one (defaults otherwise). */}
          <PortalBrandVars />

          {/* Portal-specific top navigation bar */}
          <PortalHeader />

          {/* Content */}
          <div className="flex flex-1 flex-col">{children}</div>

          {/* Portal-specific footer */}
          <footer className="py-6 text-center text-xs text-slate-500">
            {t("footer.poweredBy")}
          </footer>
        </div>
      </ConfirmDialogProvider>
    </PortalAuthProvider>
  );
}
