/**
 * AP-1 file versions (DEC-042, BE-033/FE-054): shared types and
 * pure helpers for the Workspace + Portal file lists. The backend
 * returns only current versions in lists; history comes from the
 * versions endpoint, newest first.
 */

/** AP-4 (BE-036): one issued invoice still owed on the project. */
export interface OutstandingInvoice {
  id: number;
  number: string;
  balance_due: string | number;
  currency: string | null;
  due_date: string | null;
}

export type DownloadLockReason =
  | "not_locked"
  | "outstanding_invoices"
  | "payment_complete"
  | "no_outstanding_invoices";

/** AP-4 (BE-036): derived payment download-lock state, both surfaces. */
export interface DownloadLockState {
  armed: boolean;
  effective_locked: boolean;
  reason: DownloadLockReason;
  outstanding_invoices: OutstandingInvoice[];
}

export interface ProjectFileItem {
  id: number;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  uploader_kind: string;
  client_visible: boolean;
  version_group_id?: number;
  version_number?: number;
  is_current_version?: boolean;
  /** AP-3 (BE-035): comments pinned to this version, for the badge. */
  comments_count?: number;
  /** AP-4 (BE-036): armed flag + derived lock state. */
  download_locked?: boolean;
  download_lock?: DownloadLockState | null;
  created_at: string;
  uploaded_by?: { id: number; name: string } | null;
}

/**
 * Normalised lock state for rendering. Payloads from before BE-036
 * (or partial fixtures) fall back to the armed flag alone, treated
 * as armed-but-open until the backend says otherwise — the Portal
 * download gate itself is always enforced server-side.
 */
export function downloadLockState(
  file: Pick<ProjectFileItem, "download_locked" | "download_lock">,
): DownloadLockState {
  const lock = file.download_lock;
  if (lock) {
    return {
      armed: !!lock.armed,
      effective_locked: !!lock.effective_locked,
      reason: lock.reason ?? "not_locked",
      outstanding_invoices: Array.isArray(lock.outstanding_invoices)
        ? lock.outstanding_invoices
        : [],
    };
  }
  const armed = !!file.download_locked;
  return {
    armed,
    effective_locked: false,
    reason: armed ? "no_outstanding_invoices" : "not_locked",
    outstanding_invoices: [],
  };
}

/** True while the Portal client download is actually blocked. */
export function isDownloadBlocked(
  file: Pick<ProjectFileItem, "download_locked" | "download_lock">,
): boolean {
  return downloadLockState(file).effective_locked;
}

/**
 * Chip kind for a file row: blocked (armed + money owed), armedOpen
 * (armed but currently downloadable), or null (no lock UI at all).
 */
export function downloadLockChipKind(
  file: Pick<ProjectFileItem, "download_locked" | "download_lock">,
): "blocked" | "armedOpen" | null {
  const lock = downloadLockState(file);
  if (!lock.armed) return null;
  return lock.effective_locked ? "blocked" : "armedOpen";
}

/**
 * Map a failed lock toggle to an i18n key suffix under
 * Common.downloadLock — never surface a raw status/code.
 */
export function downloadLockErrorKey(status: number | null | undefined): string {
  if (status === 403 || status === 404) return "errors.notAvailable";
  return "errors.generic";
}

/** Chip label for a version number, e.g. v2. Locale-neutral. */
export function versionLabel(versionNumber: number | null | undefined): string {
  return `v${Math.max(1, Math.floor(versionNumber ?? 1))}`;
}

/** Human file size with locale decimal separator, e.g. 1.5 MB / 1,5 MB. */
export function formatFileSize(bytes: number | null | undefined, locale: string): string {
  const value = Math.max(0, Number(bytes ?? 0));
  const units = ["B", "KB", "MB", "GB"];
  let size = value;
  let unit = 0;
  while (size >= 1024 && unit < units.length - 1) {
    size /= 1024;
    unit += 1;
  }
  const formatted = new Intl.NumberFormat(locale, {
    maximumFractionDigits: unit === 0 ? 0 : 1,
  }).format(size);
  return `${formatted} ${units[unit]}`;
}

/**
 * After uploading a new version, swap the group's previous current
 * row for the new one at the top of the list (lists show current
 * versions only, newest activity first).
 */
export function replaceCurrentVersion<T extends ProjectFileItem>(list: T[], next: T): T[] {
  const groupId = next.version_group_id ?? next.id;
  return [next, ...list.filter((f) => (f.version_group_id ?? f.id) !== groupId)];
}

/**
 * Map a failed versions request to an i18n key suffix under
 * Common.fileVersions — never surface a raw status/code to the user.
 */
export function versionErrorKey(status: number | null | undefined): string {
  if (status === 403 || status === 404) return "errors.notAvailable";
  if (status === 422) return "errors.invalidFile";
  return "errors.generic";
}
