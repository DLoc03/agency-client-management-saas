import { describe, expect, it } from "vitest";
import { avatarGroupModel, collaboratorErrorKey, taskTeam } from "./collaborators";
import type { TaskPerson } from "./types";

const person = (id: number): TaskPerson => ({ id, name: `Person ${id}` });

describe("taskTeam / avatarGroupModel (FE-061)", () => {
  it("puts the accountable assignee first, then collaborators", () => {
    const team = taskTeam({ assignee: person(1), collaborators: [person(2), person(3)] });
    expect(team.map((p) => p.id)).toEqual([1, 2, 3]);
  });

  it("shows at most 3 avatars and collapses the rest into +N", () => {
    const model = avatarGroupModel({
      assignee: person(1),
      collaborators: [person(2), person(3), person(4), person(5)],
    });
    expect(model.visible.map((p) => p.id)).toEqual([1, 2, 3]);
    expect(model.overflow).toBe(2);
    expect(model.names).toHaveLength(5);
  });

  it("has no overflow at exactly 3 people", () => {
    const model = avatarGroupModel({ assignee: person(1), collaborators: [person(2), person(3)] });
    expect(model.visible).toHaveLength(3);
    expect(model.overflow).toBe(0);
  });

  it("works without an assignee and dedupes the assignee", () => {
    expect(taskTeam({ assignee: null, collaborators: [person(2)] }).map((p) => p.id)).toEqual([2]);
    expect(
      taskTeam({ assignee: person(1), collaborators: [person(1), person(2)] }).map((p) => p.id),
    ).toEqual([1, 2]);
    expect(avatarGroupModel({ assignee: null, collaborators: [] }).visible).toEqual([]);
  });
});

describe("collaboratorErrorKey", () => {
  it("maps backend codes to localized keys, never raw codes", () => {
    expect(collaboratorErrorKey({ code: "TASK_COLLABORATOR_IS_ASSIGNEE" })).toBe(
      "task.collaboratorIsAssignee",
    );
    expect(collaboratorErrorKey({ code: "CROSS_TENANT_REFERENCE" })).toBe(
      "task.collaboratorNotStaff",
    );
    expect(collaboratorErrorKey(new Error("boom"))).toBe("errors.updateFailed");
    expect(collaboratorErrorKey(null)).toBe("errors.updateFailed");
  });
});
