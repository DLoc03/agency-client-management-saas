import type { ReactNode } from "react";

/**
 * PortalCard — FE-038 (Portal redesign, Part 1 foundation).
 * The one card surface for the whole Portal: white, NO border, with
 * the Portal's OWN radius and shadow values from the PO brief —
 * radius 14px, shadow 0 1px 2px rgba(16,24,40,.04),
 * 0 4px 16px rgba(16,24,40,.06) — held in the --portal-card-*
 * variables on .portal-scope (globals.css). The Workspace
 * --radius-card / --shadow-soft tokens are deliberately NOT reused
 * here (PO decision 2026-12-09: Portal carries its own values).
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
