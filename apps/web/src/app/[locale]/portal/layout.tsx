/**
 * Client Portal Layout — FE-003
 * Distinct layout from internal agency app:
 * - Dedicated Portal branding (Client Portal)
 * - PortalAuthProvider context
 * - Language switcher
 */

import { ConfirmDialogProvider } from "@/components/ui/ConfirmDialog";
import { PortalAuthProvider } from "@/lib/portal-auth";
import { PortalHeader } from "@/components/portal/PortalHeader";
import type { ReactNode } from "react";

export default function PortalLayout({ children }: { children: ReactNode }) {
  return (
    <PortalAuthProvider>
      <ConfirmDialogProvider>
        <div className="portal-backdrop flex min-h-screen flex-col text-slate-900">
          {/* Portal-specific top navigation bar */}
          <PortalHeader />

          {/* Content */}
          <div className="flex flex-1 flex-col">{children}</div>

          {/* Portal-specific footer */}
          <footer className="border-t border-emerald-100/80 bg-white/70 py-4 text-center text-xs text-slate-500 backdrop-blur-xl">
            Brewbase — Client Portal
          </footer>
        </div>
      </ConfirmDialogProvider>
    </PortalAuthProvider>
  );
}
