"use client";

/**
 * AP-4 payment download-lock chip (DEC-042, FE-057), shared by
 * Workspace and Portal file rows. One line, borderless soft tint:
 * blocked is semantic amber on both surfaces (payment pending, not
 * an error), armed-but-open uses the surface identity (violet
 * Workspace, agency brand Portal with the white-brand guard via
 * --brand-tint/--brand-ink). The reason rides in the tooltip; the
 * Portal row also spells it out with the outstanding invoices.
 */

import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import {
  downloadLockChipKind,
  downloadLockState,
  type ProjectFileItem,
} from "@/lib/projects/files";

export function DownloadLockChip({
  file,
  surface,
}: {
  file: Pick<ProjectFileItem, "download_locked" | "download_lock">;
  surface: "app" | "portal";
}) {
  const c = useTranslations("Common.downloadLock");
  const kind = downloadLockChipKind(file);
  if (!kind) return null;

  const lock = downloadLockState(file);
  const reasonText =
    lock.reason === "outstanding_invoices"
      ? c("reasonOutstanding")
      : lock.reason === "payment_complete"
        ? c("reasonPaymentComplete")
        : c("reasonNoOutstanding");

  const tone =
    kind === "blocked"
      ? "bg-amber-100 text-amber-800"
      : surface === "portal"
        ? "bg-[var(--brand-tint)] text-[var(--brand-ink)]"
        : "bg-violet-100 text-violet-700";

  return (
    <span
      title={reasonText}
      className={`inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold ${tone}`}
    >
      <Icon name={kind === "blocked" ? "lock" : "lock-open"} className="h-3 w-3" />
      {kind === "blocked" ? c("locked") : c("armedOpen")}
    </span>
  );
}
