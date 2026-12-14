/**
 * PhaseBar — FE-038 (Portal redesign, Part 2).
 * Project progress as a segmented bar: one segment per CLIENT-VISIBLE
 * milestone (the Portal project payload only ever carries visible
 * milestones), each segment filled to that milestone's own progress
 * percent. Progress is therefore phase-based — never a task counter
 * and never the project-level task percent. Segment fill uses the
 * agency brand colour; the track is a flat neutral grey. No numbers
 * are printed on the bar itself — the caller renders the
 * "Phase x/y · name" and "Next milestone" lines.
 */
export interface PhaseSegment {
  id: number;
  progress_percent: number;
}

export function PhaseBar({ segments }: { segments: PhaseSegment[] }) {
  if (segments.length === 0) return null;
  return (
    <div className="flex min-w-0 gap-1.5" aria-hidden>
      {segments.map((segment) => {
        const pct = Math.max(0, Math.min(100, Math.round(segment.progress_percent ?? 0)));
        return (
          <div key={segment.id} className="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-slate-200">
            <div
              className="h-full rounded-full bg-[var(--brand-ink)] transition-all"
              style={{ width: `${pct}%` }}
            />
          </div>
        );
      })}
    </div>
  );
}
