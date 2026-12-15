import { describe, expect, it } from "vitest";
import {
  approvalDueErrorKey,
  approvalDueState,
  formatDueDate,
  sortApprovalsByDue,
} from "./approvals";

describe("approvalDueState", () => {
  const today = "2026-12-15";
  it("is none without a due date or once responded", () => {
    expect(approvalDueState({ status: "pending", due_date: null }, today)).toBe("none");
    expect(approvalDueState({ status: "approved", due_date: "2026-12-01", is_overdue: true }, today)).toBe("none");
  });
  it("trusts the backend overdue flag", () => {
    expect(approvalDueState({ status: "pending", due_date: "2026-12-20", is_overdue: true }, today)).toBe("overdue");
  });
  it("marks due today and upcoming", () => {
    expect(approvalDueState({ status: "pending", due_date: today }, today)).toBe("due_today");
    expect(approvalDueState({ status: "pending", due_date: "2026-12-20" }, today)).toBe("upcoming");
  });
  it("never reads a past date as upcoming", () => {
    expect(approvalDueState({ status: "pending", due_date: "2026-12-14" }, today)).toBe("overdue");
  });
});

describe("sortApprovalsByDue", () => {
  it("puts pending soonest-deadline first, no-deadline last, responded after", () => {
    const list = [
      { id: 1, status: "approved", due_date: "2026-12-01", created_at: "2026-12-10" },
      { id: 2, status: "pending", due_date: null, created_at: "2026-12-12" },
      { id: 3, status: "pending", due_date: "2026-12-20", created_at: "2026-12-11" },
      { id: 4, status: "pending", due_date: "2026-12-16", created_at: "2026-12-09" },
    ];
    expect(sortApprovalsByDue(list).map((a) => a.id)).toEqual([4, 3, 2, 1]);
  });
});

describe("formatDueDate / approvalDueErrorKey", () => {
  it("formats vi and en without timezone shift", () => {
    expect(formatDueDate("2026-12-30", "vi")).toBe("30/12/2026");
    expect(formatDueDate("2026-12-30", "en")).toBe("Dec 30, 2026");
  });
  it("maps failures to localized keys", () => {
    expect(approvalDueErrorKey(422)).toBe("errors.alreadyResponded");
    expect(approvalDueErrorKey(403)).toBe("errors.notAvailable");
    expect(approvalDueErrorKey(500)).toBe("errors.generic");
  });
});
