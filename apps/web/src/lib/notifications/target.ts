import type { NotificationItem } from "./types";

const TASK_TYPES = new Set([
  "task.assigned",
  "task.collaborator_added",
  "task.status_changed",
  "task.commented",
  "reminder.task_due",
  "reminder.task_overdue",
]);

export function notificationTarget(n: NotificationItem): string | null {
  const d = (n.data || {}) as Record<string, unknown>;
  if (TASK_TYPES.has(n.type)) {
    if (d.project_id && d.task_id) {
      return `/projects/${d.project_id}/tasks/${d.task_id}`;
    }
    if (d.project_id) return `/projects/${d.project_id}`;
    return null;
  }
  // AP-3 deep link: open the file-comment dialog on the project
  // page for the exact version the client commented on.
  if (n.type === "portal.comment" && d.project_id && d.file_id) {
    const q = new URLSearchParams({
      fileComments: String(d.file_id),
      fileName: String(d.file_name ?? ""),
      fileVersion: String(d.file_version_number ?? 1),
    });
    return `/projects/${d.project_id}?${q.toString()}`;
  }
  if (d.invoice_id) return `/invoices/${d.invoice_id}`;
  if (n.type === "reminder.lead_followup" && d.lead_id) return `/leads/${d.lead_id}`;
  if (d.project_id) return `/projects/${d.project_id}`;
  return null;
}
