/**
 * AP-1 file versions (DEC-042, BE-033/FE-054): shared types and
 * pure helpers for the Workspace + Portal file lists. The backend
 * returns only current versions in lists; history comes from the
 * versions endpoint, newest first.
 */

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
  created_at: string;
  uploaded_by?: { id: number; name: string } | null;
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
