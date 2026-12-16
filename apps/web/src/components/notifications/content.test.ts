import { describe, expect, it } from "vitest";
import { buildNotificationContent, type NotificationTranslate } from "./content";
import type { NotificationItem } from "@/lib/notifications/types";

interface Call {
  key: string;
  values?: Record<string, string>;
}

function makeTranslator(): { t: NotificationTranslate; calls: Call[] } {
  const calls: Call[] = [];
  const t: NotificationTranslate = (key, values) => {
    calls.push({ key, values });
    return key;
  };
  return { t, calls };
}

const tp: NotificationTranslate = (key) =>
  key === "taskStatuses.in_progress" ? "In progress" : key;
const tf: NotificationTranslate = (key) =>
  key === "statuses.paid" ? "Paid" : key;

function item(type: string, data: Record<string, unknown>): NotificationItem {
  return { id: 1, type, data, read_at: null, created_at: null };
}

describe("buildNotificationContent", () => {
  const cases: Array<{
    name: string;
    notification: NotificationItem;
    expectedKey: string;
    expectedValues: Record<string, string>;
  }> = [
    {
      name: "task.assigned",
      notification: item("task.assigned", {
        actor_name: "Ann",
        task_title: "Fix bug",
      }),
      expectedKey: "types.task_assigned",
      expectedValues: { actor: "Ann", task: "Fix bug" },
    },
    {
      name: "task.reassigned",
      notification: item("task.reassigned", {
        actor_name: "Ann",
        task_title: "Fix bug",
        new_assignee_name: "Bob",
      }),
      expectedKey: "types.task_reassigned",
      expectedValues: { actor: "Ann", task: "Fix bug", assignee: "Bob" },
    },
    {
      name: "task.reassigned unassigned",
      notification: item("task.reassigned", {
        actor_name: "Ann",
        task_title: "Fix bug",
        new_assignee_name: null,
      }),
      expectedKey: "types.task_reassigned_unassigned",
      expectedValues: { actor: "Ann", task: "Fix bug" },
    },
    {
      name: "task.status_changed",
      notification: item("task.status_changed", {
        actor_name: "Ann",
        task_title: "Fix bug",
        from_status: "todo",
        to_status: "in_progress",
      }),
      expectedKey: "types.task_status_changed",
      expectedValues: {
        actor: "Ann",
        task: "Fix bug",
        from: "taskStatuses.todo",
        to: "In progress",
      },
    },
    {
      name: "task.collaborator_added",
      notification: item("task.collaborator_added", {
        actor_name: "Ann",
        task_title: "Fix bug",
      }),
      expectedKey: "types.task_collaborator_added",
      expectedValues: { actor: "Ann", task: "Fix bug" },
    },
    {
      name: "task.commented",
      notification: item("task.commented", {
        actor_name: "Ann",
        task_title: "Fix bug",
      }),
      expectedKey: "types.task_commented",
      expectedValues: { actor: "Ann", task: "Fix bug" },
    },
    {
      name: "invoice.status_changed",
      notification: item("invoice.status_changed", {
        invoice_number: "INV-1",
        to_status: "paid",
      }),
      expectedKey: "types.invoice_status_changed",
      expectedValues: { invoice: "INV-1", status: "Paid" },
    },
    {
      name: "reminder.task_due",
      notification: item("reminder.task_due", { task_title: "Fix bug" }),
      expectedKey: "types.reminder_task_due",
      expectedValues: { task: "Fix bug" },
    },
    {
      name: "reminder.task_overdue",
      notification: item("reminder.task_overdue", { task_title: "Fix bug" }),
      expectedKey: "types.reminder_task_overdue",
      expectedValues: { task: "Fix bug" },
    },
    {
      name: "reminder.milestone_due",
      notification: item("reminder.milestone_due", { milestone_name: "M1" }),
      expectedKey: "types.reminder_milestone_due",
      expectedValues: { milestone: "M1" },
    },
    {
      name: "reminder.milestone_overdue (milestone_title fallback)",
      notification: item("reminder.milestone_overdue", {
        milestone_title: "M2",
      }),
      expectedKey: "types.reminder_milestone_overdue",
      expectedValues: { milestone: "M2" },
    },
    {
      name: "reminder.lead_followup",
      notification: item("reminder.lead_followup", { lead_name: "Lead A" }),
      expectedKey: "types.reminder_lead_followup",
      expectedValues: { lead: "Lead A" },
    },
    {
      name: "reminder.invoice_overdue",
      notification: item("reminder.invoice_overdue", {
        invoice_number: "INV-1",
      }),
      expectedKey: "types.reminder_invoice_overdue",
      expectedValues: { invoice: "INV-1" },
    },
    {
      name: "reminder.approval_due",
      notification: item("reminder.approval_due", {
        approval_title: "Design v2",
        project_name: "Project X",
        due_date: "2026-12-16",
      }),
      expectedKey: "types.reminder_approval_due",
      expectedValues: { approval: "Design v2", project: "Project X" },
    },
    {
      name: "reminder.approval_overdue",
      notification: item("reminder.approval_overdue", {
        approval_title: "Design v2",
        project_name: "Project X",
        due_date: "2026-12-14",
      }),
      expectedKey: "types.reminder_approval_overdue",
      expectedValues: { approval: "Design v2", project: "Project X" },
    },
    {
      name: "portal.comment",
      notification: item("portal.comment", {
        actor_name: "Ann",
        project_name: "Project X",
      }),
      expectedKey: "types.portal_comment",
      expectedValues: { actor: "Ann", project: "Project X" },
    },
    {
      name: "portal.comment on a file version",
      notification: item("portal.comment", {
        actor_name: "Ann",
        project_name: "Project X",
        file_id: 7,
        file_name: "deck.pdf",
        file_version_number: 2,
      }),
      expectedKey: "types.portal_file_comment",
      expectedValues: {
        actor: "Ann",
        file: "deck.pdf",
        version: "2",
        project: "Project X",
      },
    },
    {
      name: "portal.approval_response",
      notification: item("portal.approval_response", {
        actor_name: "Ann",
        project_name: "Project X",
        approval_title: "Design",
        decision: "approved",
      }),
      expectedKey: "types.portal_approval_response",
      expectedValues: {
        actor: "Ann",
        project: "Project X",
        approval: "Design",
        decision: "approved",
      },
    },
  ];

  it.each(cases)("$name maps to the expected i18n key and values", (testCase) => {
    const { t, calls } = makeTranslator();
    const result = buildNotificationContent(testCase.notification, t, tp, tf);

    expect(result).toBe(testCase.expectedKey);
    expect(calls).toHaveLength(1);
    expect(calls[0]).toEqual({
      key: testCase.expectedKey,
      values: testCase.expectedValues,
    });
  });

  it("falls back to the raw type for unknown notifications", () => {
    const { t, calls } = makeTranslator();
    const result = buildNotificationContent(item("unknown.type", {}), t, tp, tf);

    expect(result).toBe("unknown.type");
    expect(calls).toHaveLength(0);
  });

  it("keeps empty strings when status fields are absent", () => {
    const { t, calls } = makeTranslator();
    buildNotificationContent(
      item("task.status_changed", { actor_name: "Ann", task_title: "Fix bug" }),
      t,
      tp,
      tf,
    );

    expect(calls[0].values).toEqual({
      actor: "Ann",
      task: "Fix bug",
      from: "",
      to: "",
    });
  });
});
