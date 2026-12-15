import { describe, expect, it } from "vitest";
import { notificationTarget } from "./target";
import type { NotificationItem } from "./types";

function item(type: string, data: Record<string, unknown>): NotificationItem {
  return { id: 1, type, data } as NotificationItem;
}

describe("notificationTarget", () => {
  it("deep-links a file comment to the comment dialog of that version", () => {
    expect(
      notificationTarget(
        item("portal.comment", {
          project_id: 5,
          file_id: 7,
          file_name: "deck.pdf",
          file_version_number: 2,
        }),
      ),
    ).toBe("/projects/5?fileComments=7&fileName=deck.pdf&fileVersion=2");
  });

  it("keeps the plain project link for a project-thread comment", () => {
    expect(
      notificationTarget(item("portal.comment", { project_id: 5 })),
    ).toBe("/projects/5");
  });
});
