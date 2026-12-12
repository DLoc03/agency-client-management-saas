"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { Select } from "@/components/ui/Select";
import { createTimeEntry, formatMinutes, updateTimeEntry } from "@/lib/time/api";
import type { TimeEntry } from "@/lib/time/types";
import { listTasks } from "@/lib/projects/api";
import type { Task } from "@/lib/projects/types";

function toLocalInput(iso: string): string {
  const d = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function defaultInterval(): { start: string; end: string } {
  const end = new Date();
  end.setSeconds(0, 0);
  const start = new Date(end.getTime() - 60 * 60 * 1000);
  return { start: toLocalInput(start.toISOString()), end: toLocalInput(end.toISOString()) };
}

export function TimeEntryDialog({
  entry,
  presetProjectId,
  presetTaskId,
  projects,
  onClose,
  onSaved,
}: {
  entry: TimeEntry | null;
  presetProjectId?: number;
  presetTaskId?: number;
  projects: { id: number; name: string }[];
  onClose: () => void;
  onSaved: () => void;
}) {
  const t = useTranslations("Time");
  const [projectId, setProjectId] = useState("");
  const [taskId, setTaskId] = useState("");
  const [tasks, setTasks] = useState<Task[]>([]);
  const [start, setStart] = useState("");
  const [end, setEnd] = useState("");
  const [billable, setBillable] = useState(true);
  const [note, setNote] = useState("");
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (entry) {
      setProjectId(entry.project ? String(entry.project.id) : "");
      setTaskId(entry.task ? String(entry.task.id) : "");
      setStart(toLocalInput(entry.started_at));
      setEnd(toLocalInput(entry.ended_at));
      setBillable(entry.billable);
      setNote(entry.note ?? "");
    } else {
      const d = defaultInterval();
      setProjectId(presetProjectId ? String(presetProjectId) : "");
      setTaskId(presetTaskId ? String(presetTaskId) : "");
      setStart(d.start);
      setEnd(d.end);
      setBillable(true);
      setNote("");
    }
    setFieldError(null);
    setFormError(null);
  }, [entry, presetProjectId, presetTaskId]);

  useEffect(() => {
    if (!projectId) {
      setTasks([]);
      return;
    }
    let cancelled = false;
    listTasks(Number(projectId))
      .then((rows) => {
        if (!cancelled) setTasks(rows);
      })
      .catch(() => {
        if (!cancelled) setTasks([]);
      });
    return () => {
      cancelled = true;
    };
  }, [projectId]);

  const durationMinutes =
    start && end ? Math.round((new Date(end).getTime() - new Date(start).getTime()) / 60000) : 0;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setFieldError(null);
    setFormError(null);
    if (!projectId) {
      setFieldError(t("errors.projectRequired"));
      return;
    }
    if (!start || !end || durationMinutes <= 0 || durationMinutes > 24 * 60) {
      setFieldError(t("errors.intervalInvalid"));
      return;
    }
    const payload = {
      project_id: Number(projectId),
      task_id: taskId ? Number(taskId) : null,
      started_at: new Date(start).toISOString(),
      ended_at: new Date(end).toISOString(),
      billable,
      note: note.trim() || null,
    };
    setSaving(true);
    try {
      if (entry) await updateTimeEntry(entry.id, payload);
      else await createTimeEntry(payload);
      onSaved();
      onClose();
    } catch (err) {
      const code = (err as { code?: string }).code;
      if (code === "TIME_ENTRY_BILLED_LOCKED") setFormError(t("errors.billedLocked"));
      else if (code === "CROSS_TENANT_REFERENCE") setFormError(t("errors.crossTenant"));
      else setFormError(err instanceof Error ? err.message : t("errors.saveFailed"));
    } finally {
      setSaving(false);
    }
  };

  const inputCls = "w-full rounded-md border border-border bg-white px-3 py-2 text-sm";

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <form
        onSubmit={handleSubmit}
        className="scrollbar-thin relative max-h-[calc(100dvh-2rem)] w-full max-w-lg space-y-4 overflow-y-auto rounded-2xl bg-white p-6 shadow-soft-lg"
      >
        <h2 className="text-lg font-semibold">
          {entry ? t("dialog.editTitle") : t("dialog.createTitle")}
        </h2>
        {formError && (
          <div className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{formError}</div>
        )}
        {entry?.edited_at && entry.original_duration_minutes !== null && (
          <p className="text-xs text-muted-foreground">
            {t("dialog.editedTrace", {
              duration: formatMinutes(entry.original_duration_minutes),
              when: new Date(entry.edited_at).toLocaleString(),
            })}
          </p>
        )}
        <div className="space-y-2">
          <label className="text-sm font-medium">
            {t("fields.project")} <span className="text-red-500" aria-hidden="true">*</span>
          </label>
          <Select
            value={projectId}
            onValueChange={(v) => {
              setProjectId(v);
              setTaskId("");
            }}
            options={projects.map((p) => ({ value: String(p.id), label: p.name }))}
            placeholder={t("placeholders.project")}
            className="w-full"
          />
        </div>
        <div className="space-y-2">
          <label className="text-sm font-medium">{t("fields.task")}</label>
          <Select
            value={taskId}
            onValueChange={setTaskId}
            options={[
              { value: "", label: t("placeholders.task") },
              ...tasks.map((task) => ({ value: String(task.id), label: task.title })),
            ]}
            placeholder={t("placeholders.task")}
            disabled={!projectId}
            className="w-full"
          />
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-2">
            <label className="text-sm font-medium">
              {t("fields.startedAt")} <span className="text-red-500" aria-hidden="true">*</span>
            </label>
            <input
              type="datetime-local"
              required
              value={start}
              onChange={(e) => setStart(e.target.value)}
              className={inputCls}
            />
          </div>
          <div className="space-y-2">
            <label className="text-sm font-medium">
              {t("fields.endedAt")} <span className="text-red-500" aria-hidden="true">*</span>
            </label>
            <input
              type="datetime-local"
              required
              value={end}
              onChange={(e) => setEnd(e.target.value)}
              className={inputCls}
            />
          </div>
        </div>
        {durationMinutes > 0 && (
          <p className="text-sm text-muted-foreground">
            {t("fields.duration")}:{" "}
            <span className="font-semibold text-foreground">{formatMinutes(durationMinutes)}</span>
          </p>
        )}
        {fieldError && <p className="text-sm text-red-700">{fieldError}</p>}
        <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
          <input
            type="checkbox"
            checked={billable}
            onChange={(e) => setBillable(e.target.checked)}
            className="h-4 w-4"
          />
          {t("fields.billable")}
        </label>
        <div className="space-y-2">
          <label className="text-sm font-medium">{t("fields.note")}</label>
          <textarea
            value={note}
            onChange={(e) => setNote(e.target.value)}
            placeholder={t("placeholders.note")}
            rows={3}
            maxLength={1000}
            className={inputCls}
          />
        </div>
        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button
            type="button"
            onClick={onClose}
            className="inline-flex w-full items-center justify-center rounded-md border border-border px-4 py-2 text-sm sm:w-auto"
          >
            {t("actions.cancel")}
          </button>
          <button
            type="submit"
            disabled={saving}
            className="inline-flex w-full items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50 sm:w-auto"
          >
            <Icon name="clock" className="h-4 w-4" />
            {t("actions.save")}
          </button>
        </div>
      </form>
    </div>
  );
}
