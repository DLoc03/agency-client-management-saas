import type { ReactNode } from "react";

/**
 * PortalCard — FE-038 (Portal redesign, Part 1 foundation).
 * The one card surface for the whole Portal, matching the Workspace
 * shadow language (DEC-038 §17 tokens): white, NO border, card radius
 * + the soft layered shadow. The PO mockup specifies radius 14px and
 * shadow 0 1px 2px rgba(16,24,40,.04), 0 4px 16px rgba(16,24,40,.06);
 * the Workspace tokens used here are --radius-card: 1rem (16px, +2px
 * vs the mockup) and --shadow-soft (slate-tinted, same family, with an
 * extra wide diffuse layer) — one token system wins over per-surface
 * hardcoding; the deviation is recorded in the FE-038 report.
 */
export const portalCardClass = "rounded-card bg-white shadow-soft";

export function PortalCard({
  className = "",
  children,
}: {
  className?: string;
  children: ReactNode;
}) {
  return <div className={`${portalCardClass} ${className}`}>{children}</div>;
}
