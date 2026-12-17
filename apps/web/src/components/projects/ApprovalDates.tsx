"use client";

/**
 * FIX-094 reconciliation dates, shared by the Workspace and
 * Portal approval lists: every request shows when it was created,
 * and a responded request also shows when it was approved /
 * sent back for changes — date and time in the agency timezone,
 * regardless of whether a response comment exists. Without this,
 * a same-day approval (e.g. 0 minutes after creation in BI-3)
 * could not be reconciled from the approval list itself.
 */

import { useLocale, useTranslations } from "next-intl";
import {
  approvalRespondedLabelKey,
  formatApprovalDateTime,
} from "@/lib/projects/approvals";

export interface ApprovalDateFields {
  status: string;
  created_at?: string | null;
  responded_at?: string | null;
}

export function ApprovalDates({
  approval,
  timeZone,
  className,
}: {
  approval: ApprovalDateFields;
  timeZone?: string | null;
  className?: string;
}) {
  const c = useTranslations("Common");
  const locale = useLocale();
  const created = formatApprovalDateTime(approval.created_at, locale, timeZone);
  const responded = formatApprovalDateTime(
    approval.responded_at,
    locale,
    timeZone,
  );
  if (!created && !responded) return null;

  const parts: string[] = [];
  if (created) parts.push(c("approvalDates.createdAt", { date: created }));
  if (responded)
    parts.push(c(approvalRespondedLabelKey(approval.status), { date: responded }));

  return <p className={className}>{parts.join(" · ")}</p>;
}
