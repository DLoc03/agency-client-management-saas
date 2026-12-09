/**
 * StatusDot — FE-038 (Portal redesign, Part 2).
 * The one status presentation for the whole Portal: a 7–8px dot plus
 * a text label, with the tone semantics fixed by the PO brief —
 *   action   (orange #F79009): the client has to do something
 *   progress (blue   #2E90FA): the agency is working on it
 *   done     (green  #17B26A): finished / approved / settled
 *   idle     (grey):           not started yet
 * The label always comes from i18n at the call site; this component
 * only owns the dot colour + layout so every Portal surface reads
 * the same way.
 */
export type StatusTone = "action" | "progress" | "done" | "idle";

const dotColor: Record<StatusTone, string> = {
  action: "#F79009",
  progress: "#2E90FA",
  done: "#17B26A",
  idle: "#98A2B3",
};

export function StatusDot({
  tone,
  label,
  className = "",
}: {
  tone: StatusTone;
  label: string;
  className?: string;
}) {
  return (
    <span className={`inline-flex items-center gap-1.5 text-sm text-slate-600 ${className}`}>
      <span
        aria-hidden
        className="h-2 w-2 shrink-0 rounded-full"
        style={{ backgroundColor: dotColor[tone] }}
      />
      <span className="whitespace-nowrap">{label}</span>
    </span>
  );
}

/** Project status (Portal payload) → StatusDot tone. Draft and
 *  cancelled projects never reach the Portal, so they need no tone. */
export function projectStatusTone(status: string): StatusTone {
  switch (status) {
    case "in_progress":
      return "progress";
    case "completed":
      return "done";
    default:
      return "idle";
  }
}
