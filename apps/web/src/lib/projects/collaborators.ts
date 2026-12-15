import type { Task, TaskPerson } from "./types";

/**
 * FE-061 (DEC-043): the task team for the Avatar Group — the
 * accountable assignee first, then collaborators. PO rule
 * 2026-12-15: show at most 3 avatars (assignee included), the rest
 * collapse into a "+N" chip.
 */
export const AVATAR_GROUP_MAX = 3;

export interface AvatarGroupModel {
  visible: TaskPerson[];
  overflow: number;
  /** Every team member name, for the tooltip / aria-label. */
  names: string[];
}

export function taskTeam(task: Pick<Task, "assignee" | "collaborators">): TaskPerson[] {
  const team: TaskPerson[] = [];
  if (task.assignee) team.push(task.assignee);
  for (const person of task.collaborators ?? []) {
    if (!team.some((p) => p.id === person.id)) team.push(person);
  }
  return team;
}

export function avatarGroupModel(
  task: Pick<Task, "assignee" | "collaborators">,
  max: number = AVATAR_GROUP_MAX,
): AvatarGroupModel {
  const team = taskTeam(task);
  return {
    visible: team.slice(0, max),
    overflow: Math.max(0, team.length - max),
    names: team.map((p) => p.name),
  };
}

/** Localized message key for a collaborator add/remove failure. */
export function collaboratorErrorKey(error: unknown): string {
  const code = (error as { code?: string } | null)?.code;
  switch (code) {
    case "TASK_COLLABORATOR_IS_ASSIGNEE":
      return "task.collaboratorIsAssignee";
    case "CROSS_TENANT_REFERENCE":
      return "task.collaboratorNotStaff";
    case "FORBIDDEN":
      return "task.collaboratorForbidden";
    default:
      return "errors.updateFailed";
  }
}
