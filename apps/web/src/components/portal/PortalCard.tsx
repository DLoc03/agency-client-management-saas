import type { ReactNode } from "react";

/**
 * PortalCard — FE-038 foundation, FE-052 sync (PO 2026-12-14).
 * The one card surface for the whole Portal, now in the same card
 * language as Workspace / Platform Console (§17): white, NO border,
 * 16px radius, soft layered shadow — held in the --portal-card-*
 * variables on .portal-scope (globals.css), equal to the Workspace
 * --radius-card / --shadow-soft tokens.
 */
export const portalCardClass =
  "rounded-[var(--portal-card-radius)] bg-white shadow-[var(--portal-card-shadow)]";

export function PortalCard({
  className = "",
  children,
}: {
  className?: string;
  children: ReactNode;
}) {
  return <div className={`${portalCardClass} ${className}`}>{children}</div>;
}
