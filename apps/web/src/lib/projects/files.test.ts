import { describe, expect, it } from "vitest";
import {
  downloadLockChipKind,
  downloadLockErrorKey,
  downloadLockState,
  formatFileSize,
  isDownloadBlocked,
  replaceCurrentVersion,
  versionErrorKey,
  versionLabel,
  type ProjectFileItem,
} from "./files";

const file = (partial: Partial<ProjectFileItem>): ProjectFileItem => ({
  id: 1,
  original_name: "a.pdf",
  mime_type: "application/pdf",
  size_bytes: 10,
  uploader_kind: "staff",
  client_visible: true,
  created_at: "2026-12-14T00:00:00Z",
  ...partial,
});

describe("versionLabel", () => {
  it("labels versions from v1", () => {
    expect(versionLabel(1)).toBe("v1");
    expect(versionLabel(3)).toBe("v3");
    expect(versionLabel(undefined)).toBe("v1");
    expect(versionLabel(0)).toBe("v1");
  });
});

describe("formatFileSize", () => {
  it("formats bytes and megabytes per locale", () => {
    expect(formatFileSize(512, "en")).toBe("512 B");
    expect(formatFileSize(1536, "en")).toBe("1.5 KB");
    expect(formatFileSize(20 * 1024 * 1024, "en")).toBe("20 MB");
    expect(formatFileSize(null, "vi")).toContain("0");
  });
});

describe("replaceCurrentVersion", () => {
  it("swaps the group row for the new version on top", () => {
    const old = file({ id: 5, version_group_id: 5, version_number: 1 });
    const other = file({ id: 9, version_group_id: 9, version_number: 2 });
    const next = file({ id: 12, version_group_id: 5, version_number: 2 });
    expect(replaceCurrentVersion([old, other], next).map((f) => f.id)).toEqual([12, 9]);
  });
});

describe("versionErrorKey", () => {
  it("never exposes raw statuses", () => {
    expect(versionErrorKey(404)).toBe("errors.notAvailable");
    expect(versionErrorKey(403)).toBe("errors.notAvailable");
    expect(versionErrorKey(422)).toBe("errors.invalidFile");
    expect(versionErrorKey(500)).toBe("errors.generic");
    expect(versionErrorKey(undefined)).toBe("errors.generic");
  });
});

describe("download lock (AP-4, FE-057)", () => {
  const outstanding = [
    { id: 7, number: "INV-2026-0007", balance_due: 120, currency: "EUR", due_date: "2026-12-20" },
  ];

  it("reads the derived state from the payload", () => {
    const f = file({
      download_locked: true,
      download_lock: {
        armed: true,
        effective_locked: true,
        reason: "outstanding_invoices",
        outstanding_invoices: outstanding,
      },
    });
    expect(downloadLockState(f).outstanding_invoices).toEqual(outstanding);
    expect(isDownloadBlocked(f)).toBe(true);
    expect(downloadLockChipKind(f)).toBe("blocked");
  });

  it("armed but open shows the armed chip, not blocked", () => {
    for (const reason of ["payment_complete", "no_outstanding_invoices"] as const) {
      const f = file({
        download_locked: true,
        download_lock: { armed: true, effective_locked: false, reason, outstanding_invoices: [] },
      });
      expect(isDownloadBlocked(f)).toBe(false);
      expect(downloadLockChipKind(f)).toBe("armedOpen");
    }
  });

  it("unarmed files render no lock chip", () => {
    expect(downloadLockChipKind(file({}))).toBeNull();
    expect(
      downloadLockChipKind(
        file({
          download_locked: false,
          download_lock: { armed: false, effective_locked: false, reason: "not_locked", outstanding_invoices: [] },
        }),
      ),
    ).toBeNull();
  });

  it("falls back to the armed flag on pre-BE-036 payloads", () => {
    const f = file({ download_locked: true });
    expect(downloadLockState(f)).toEqual({
      armed: true,
      effective_locked: false,
      reason: "no_outstanding_invoices",
      outstanding_invoices: [],
    });
    expect(isDownloadBlocked(f)).toBe(false);
  });

  it("never exposes raw statuses on toggle errors", () => {
    expect(downloadLockErrorKey(403)).toBe("errors.notAvailable");
    expect(downloadLockErrorKey(404)).toBe("errors.notAvailable");
    expect(downloadLockErrorKey(500)).toBe("errors.generic");
    expect(downloadLockErrorKey(undefined)).toBe("errors.generic");
  });
});
