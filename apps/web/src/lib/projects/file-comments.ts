/**
 * AP-3 file comments (DEC-042, BE-035/FE-056): shared types and
 * pure helpers for the Workspace + Portal comment thread pinned to
 * one concrete file version. Editing is the author's alone;
 * deleting is the author, or the Owner/Admin on the staff side.
 */

export interface FileCommentItem {
  id: number;
  file_id?: number | null;
  file_version_number?: number | null;
  author?: { id: number; name: string } | null;
  author_kind: string;
  body: string;
  created_at: string;
  updated_at?: string;
}

/** Only the author may edit a comment, on both surfaces. */
export function canEditFileComment(
  comment: Pick<FileCommentItem, "author">,
  currentUserId: number | null | undefined,
): boolean {
  return currentUserId != null && comment.author?.id === currentUserId;
}

/**
 * Delete: the author, or a staff moderator (Owner/Admin). Clients
 * delete only their own — canModerate stays false on Portal.
 */
export function canDeleteFileComment(
  comment: Pick<FileCommentItem, "author">,
  currentUserId: number | null | undefined,
  canModerate: boolean,
): boolean {
  return canModerate || canEditFileComment(comment, currentUserId);
}

/** Edited marker: updated meaningfully after creation. */
export function isEditedFileComment(
  comment: Pick<FileCommentItem, "created_at" | "updated_at">,
): boolean {
  if (!comment.updated_at) return false;
  const created = Date.parse(comment.created_at);
  const updated = Date.parse(comment.updated_at);
  return Number.isFinite(created) && Number.isFinite(updated) && updated - created > 1000;
}

/**
 * Map a failed comments request to an i18n key suffix under
 * Common.fileComments — never surface a raw status/code.
 */
export function fileCommentErrorKey(status: number | null | undefined): string {
  if (status === 403 || status === 404) return "errors.notAvailable";
  if (status === 422) return "errors.invalid";
  return "errors.generic";
}
