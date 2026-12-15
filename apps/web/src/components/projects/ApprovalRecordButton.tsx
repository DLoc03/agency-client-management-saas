"use client";

/**
 * AP-5 acceptance-record download (DEC-042, FE-058), shared by the
 * Workspace and Portal approval lists. Renders only for responded
 * requests (approved / changes requested) — a pending request has
 * no outcome to record. The PDF streams through the surface BFF;
 * the backend-provided localized filename survives, failures show
 * localized copy in place, never a raw status/code. Portal follows
 * the agency brand with the white guard (--brand-tint/--brand-ink),
 * Workspace the violet identity; buttons size to content on
 * desktop and stretch full width on mobile (PO button rule).
 */

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import {
  approvalRecordErrorKey,
  approvalRecordPath,
  isApprovalResponded,
  recordFilenameFromDisposition,
} from "@/lib/projects/approvals";

export function ApprovalRecordButton({
  surface,
  projectId,
  approvalId,
  status,
}: {
  surface: "app" | "portal";
  projectId: string | number;
  approvalId: number;
  status: string;
}) {
  const c = useTranslations("Common");
  const [downloading, setDownloading] = useState(false);
  const [errorKey, setErrorKey] = useState<string | null>(null);

  if (!isApprovalResponded(status)) return null;

  const handleDownload = async () => {
    setDownloading(true);
    setErrorKey(null);
    const path = approvalRecordPath(surface, projectId, approvalId);
    try {
      const res = await fetch(path, { headers: { Accept: "application/pdf" } });
      expireSessionIfUnauthorized(
        surface === "portal" ? "portal" : "staff",
        res.status,
        path,
      );
      if (!res.ok) {
        setErrorKey(approvalRecordErrorKey(res.status));
        return;
      }
      const filename = recordFilenameFromDisposition(
        res.headers.get("content-disposition"),
        `acceptance-record-${approvalId}.pdf`,
      );
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = filename;
      document.body.appendChild(anchor);
      anchor.click();
      document.body.removeChild(anchor);
      URL.revokeObjectURL(url);
    } catch {
      setErrorKey(approvalRecordErrorKey(null));
    } finally {
      setDownloading(false);
    }
  };

  const tone =
    surface === "portal"
      ? "bg-[var(--brand-tint)] text-[var(--brand-ink)] hover:opacity-80"
      : "bg-violet-50 text-violet-700 hover:bg-violet-100";

  return (
    <span className="block">
      <button
        type="button"
        disabled={downloading}
        onClick={handleDownload}
        className={`inline-flex w-full cursor-pointer items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-3 py-1.5 text-xs font-medium transition disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto ${tone}`}
      >
        <Icon name="file-text" className="h-3.5 w-3.5 shrink-0" />
        {downloading ? c("approvalRecord.downloading") : c("approvalRecord.download")}
      </button>
      {errorKey && (
        <span className="mt-1.5 block text-xs text-red-700">
          {c(`approvalRecord.${errorKey}`)}
        </span>
      )}
    </span>
  );
}
