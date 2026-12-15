"use client";

/**
 * AP-2 due-date chip (DEC-042, FE-055), shared by Workspace and
 * Portal approval lists. One line, borderless soft tint; overdue
 * is semantic red on both surfaces, upcoming uses the surface
 * identity (violet Workspace, agency brand Portal with the
 * white-brand guard via --brand-tint/--brand-ink).
 */

import { useLocale, useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import {
  approvalDueState,
  formatDueDate,
  type ApprovalDueFields,
} from "@/lib/projects/approvals";

export function ApprovalDueChip({
  approval,
  surface,
}: {
  approval: ApprovalDueFields;
  surface: "app" | "portal";
}) {
  const c = useTranslations("Common");
  const locale = useLocale();
  const state = approvalDueState(approval);
  if (state === "none" || !approval.due_date) return null;

  const date = formatDueDate(approval.due_date, locale);
  const label =
    state === "overdue"
      ? c("approvalDue.overdue", { date })
      : state === "due_today"
        ? c("approvalDue.dueToday")
        : c("approvalDue.due", { date });

  const tone =
    state === "overdue"
      ? "bg-red-100 text-red-700"
      : state === "due_today"
        ? "bg-amber-100 text-amber-800"
        : surface === "portal"
          ? "bg-[var(--brand-tint)] text-[var(--brand-ink)]"
          : "bg-violet-100 text-violet-700";

  return (
    <span
      className={`inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold ${tone}`}
    >
      <Icon name="clock" className="h-3 w-3" />
      {label}
    </span>
  );
}
