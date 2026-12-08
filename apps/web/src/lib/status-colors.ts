/**
 * Semantic colors for status badges (Product Owner feedback, acceptance
 * round 2): a status must be recognizable by color at a glance, with the
 * label text kept dark enough to read on the tinted background.
 * Pair with: whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium
 */
const TONES: Record<string, string> = {
  // Positive / healthy
  active: "bg-green-100 text-green-800",
  done: "bg-green-100 text-green-800",
  completed: "bg-green-100 text-green-800",
  paid: "bg-green-100 text-green-800",
  // In motion
  in_progress: "bg-blue-100 text-blue-800",
  in_review: "bg-blue-100 text-blue-800",
  contacted: "bg-blue-100 text-blue-800",
  sent: "bg-blue-100 text-blue-800",
  qualified: "bg-violet-100 text-violet-800",
  // Neutral / not started
  draft: "bg-slate-100 text-slate-700",
  new: "bg-slate-100 text-slate-700",
  todo: "bg-slate-100 text-slate-700",
  planned: "bg-slate-100 text-slate-700",
  // Attention
  on_hold: "bg-amber-100 text-amber-800",
  paused: "bg-amber-100 text-amber-800",
  // Negative / ended badly
  overdue: "bg-red-100 text-red-800",
  unqualified: "bg-red-100 text-red-800",
  churned: "bg-red-100 text-red-800",
  cancelled: "bg-slate-300 text-slate-800",
  inactive: "bg-red-100 text-red-800",
};

export function statusBadgeClass(status: string): string {
  return TONES[status] ?? "bg-secondary text-secondary-foreground";
}

/**
 * Priority levels render as chips too (DEC-022): the level must be
 * recognizable by color at a glance, on the same badge shell as
 * statuses. Urgent outranks high (red over rose).
 * Pair with: whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium
 */
const PRIORITY_TONES: Record<string, string> = {
  urgent: "bg-red-100 text-red-800",
  high: "bg-rose-100 text-rose-800",
  medium: "bg-amber-100 text-amber-800",
  low: "bg-slate-100 text-slate-700",
};

export function priorityBadgeClass(priority: string): string {
  return PRIORITY_TONES[priority] ?? "bg-secondary text-secondary-foreground";
}
