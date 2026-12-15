"use client";

import { Avatar } from "@/components/ui/Avatar";
import { avatarGroupModel } from "@/lib/projects/collaborators";
import type { Task } from "@/lib/projects/types";

/**
 * FE-061 (DEC-043): overlapping Avatar Group for the task team —
 * accountable assignee first, at most 3 avatars, the rest collapse
 * into a "+N" chip (PO rule 2026-12-15). Names ride the tooltip.
 */
export function TaskAvatarGroup({
  task,
  size = "md",
  overflowLabel,
}: {
  task: Pick<Task, "assignee" | "collaborators">;
  size?: "sm" | "md";
  /** Accessible label for the +N chip, e.g. "+2 more on the task team". */
  overflowLabel?: (count: number) => string;
}) {
  const model = avatarGroupModel(task);
  if (model.visible.length === 0) return <span>—</span>;
  const avatarClass =
    size === "sm" ? "h-5 w-5 text-[9px]" : "h-7 w-7 text-[10px]";
  const title = model.names.join(", ");
  return (
    <span title={title} aria-label={title} className="inline-flex items-center">
      {model.visible.map((person, index) => (
        <span
          key={person.id}
          className={`inline-flex rounded-full ring-2 ring-white ${index > 0 ? "-ml-2" : ""}`}
          style={{ zIndex: model.visible.length - index }}
        >
          <Avatar
            name={person.name}
            seed={person.id}
            userId={person.id}
            surface="app"
            className={`${avatarClass} shrink-0`}
          />
        </span>
      ))}
      {model.overflow > 0 && (
        <span
          aria-label={overflowLabel?.(model.overflow)}
          className={`-ml-2 inline-flex shrink-0 items-center justify-center rounded-full bg-slate-100 font-semibold text-slate-600 ring-2 ring-white ${avatarClass}`}
        >
          +{model.overflow}
        </span>
      )}
    </span>
  );
}
