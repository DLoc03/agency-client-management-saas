"use client";

import { usePortalAuth, type PortalProject } from "@/lib/portal-auth";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { use, useEffect, useRef, useState } from "react";
import { useLocale } from "next-intl";
import { formatMoney } from "@/lib/currency";
import Link from "next/link";
import { Avatar } from "@/components/ui/Avatar";
import { Icon } from "@/components/shell/Icon";
import { ActionMenu } from "@/components/ui/ActionMenu";
import { PortalGlassCard, PortalProgressRing, portalGlassClass } from "@/components/portal/PortalGlass";
import { Skeleton, useDelayedSkeleton } from "@/components/ui/Skeleton";
import { statusBadgeClass } from "@/lib/status-colors";

type Tab = "files" | "discussion" | "approvals" | "history";

function approvalStatusClass(status: string): string {
  switch (status) {
    case "approved": return "border-emerald-200 bg-emerald-100 text-emerald-800";
    case "changes_requested": return "border-rose-200 bg-rose-100 text-rose-800";
    default: return "border-amber-200 bg-amber-100 text-amber-800";
  }
}

function fileIcon(name: string, mime: string): string {
  const n = name.toLowerCase();
  if (mime.startsWith("image/") || /\.(png|jpe?g|gif|webp|svg|bmp)$/i.test(n)) return "image";
  if (mime === "application/pdf" || /\.pdf$/i.test(n)) return "file-text";
  if (/\.(xlsx?|csv|ods)$/i.test(n) || mime.includes("spreadsheet") || mime.includes("csv")) return "file-spreadsheet";
  if (/\.(zip|rar|7z|tar|gz)$/i.test(n) || mime.includes("zip") || mime.includes("archive")) return "archive";
  return "file";
}

function Dropzone({ onFile, label, error }: { onFile: (f: File) => void; label: string; error: string | null }) {
  const [dragging, setDragging] = useState(false);
  const [selected, setSelected] = useState<File | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  return (
    <div
      onDragOver={(e) => { e.preventDefault(); setDragging(true); }}
      onDragLeave={() => setDragging(false)}
      onDrop={(e) => { e.preventDefault(); setDragging(false); const f = e.dataTransfer.files?.[0]; if (f) { setSelected(f); onFile(f); } }}
      onClick={() => inputRef.current?.click()}
      className={`mt-4 flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed px-4 py-7 text-center transition-colors ${dragging ? "border-emerald-500 bg-emerald-50" : "border-emerald-200/80 bg-white/80 hover:border-emerald-400 hover:bg-emerald-100/70"}`}
    >
      <Icon name="upload" className="h-6 w-6 text-emerald-600" />
      <p className="mt-2 text-sm text-slate-600">{selected ? selected.name : label}</p>
      {error && <p className="mt-1 text-sm text-red-700">{error}</p>}
      <input ref={inputRef} type="file" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (f) { setSelected(f); onFile(f); } e.target.value = ""; }} />
    </div>
  );
}

interface PortalFile { id: number; original_name: string; size_bytes: number; mime_type: string; uploader_kind: string; client_visible: boolean; created_at: string; uploaded_by?: { id: number; name: string } }
interface PortalComment { id: number; body: string; author_kind: string; author_id: number; created_at: string; author?: { id: number; name: string } }
interface PortalApproval { id: number; title: string; description: string | null; status: string; response_comment: string | null; responded_at: string | null; created_at: string; responded_by?: { id: number; name: string } }
interface HistoryEvent { type: string; created_at: string; [k: string]: unknown }

function DetailSkeleton() {
  return (
    <div aria-hidden className="space-y-6">
      <Skeleton className="h-4 w-28" />
      <div className={`${portalGlassClass} p-6 sm:p-8`}>
        <div className="flex min-w-0 flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
          <div className="min-w-0 flex-1 space-y-3">
            <Skeleton className="h-8 w-2/3 max-w-full" />
            <Skeleton className="h-4 w-full" />
            <Skeleton className="h-4 w-5/6" />
            <div className="flex flex-wrap gap-3">
              <Skeleton className="h-3 w-24" />
              <Skeleton className="h-3 w-24" />
            </div>
          </div>
          <Skeleton className="h-24 w-24 rounded-full sm:h-32 sm:w-32" />
        </div>
        <div className="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <div key={i} className="rounded-2xl bg-emerald-100/60 px-4 py-3">
              <Skeleton className="h-3 w-16" />
              <Skeleton className="mt-2 h-5 w-12" />
            </div>
          ))}
        </div>
      </div>
      <div className={`${portalGlassClass} p-6 sm:p-7`}>
        <Skeleton className="h-5 w-28" />
        <div className="mt-5 space-y-5">
          {Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="flex gap-5">
              <Skeleton className="h-4 w-4 shrink-0 rounded-full" />
              <div className="min-w-0 flex-1 space-y-2 rounded-2xl bg-emerald-100/50 px-4 py-3">
                <Skeleton className="h-4 w-1/2" />
                <Skeleton className="h-2 w-full rounded-full" />
              </div>
            </div>
          ))}
        </div>
      </div>
      <div className={`${portalGlassClass} p-6 sm:p-7`}>
        <Skeleton className="h-5 w-20" />
        <div className="mt-4 space-y-2">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-14 w-full rounded-xl bg-emerald-100/70" />
          ))}
        </div>
      </div>
      <div className="flex flex-wrap gap-2 border-b border-emerald-100/80">
        {Array.from({ length: 4 }).map((_, i) => (
          <Skeleton key={i} className="h-9 w-24 rounded-lg" />
        ))}
      </div>
      <div className={`${portalGlassClass} p-6 sm:p-7`}>
        <Skeleton className="h-5 w-16" />
        <Skeleton className="mt-4 h-24 w-full rounded-2xl" />
        {Array.from({ length: 2 }).map((_, i) => (
          <Skeleton key={i} className="mt-2 h-14 w-full rounded-xl bg-emerald-100/70" />
        ))}
      </div>
    </div>
  );
}

export default function PortalProjectDetailPage({ params }: { params: Promise<{ projectId: string }> }) {
  const { projectId } = use(params);
  const { session, isLoading } = usePortalAuth();
  const router = useRouter();
  const tp = useTranslations("Portal");
  const tProject = useTranslations("Portal.projects");
  const ts = useTranslations("Projects");
  const locale = useLocale();
  const t = useTranslations("Portal");

  const [project, setProject] = useState<PortalProject | null>(null);
  const [loadError, setLoadError] = useState(false);
  const [loading, setLoading] = useState(true);
  const showSkeleton = useDelayedSkeleton(loading && !project && !loadError);
  const [tab, setTab] = useState<Tab>("files");

  const [files, setFiles] = useState<PortalFile[]>([]);
  const [filesLoading, setFilesLoading] = useState(false);
  const [comments, setComments] = useState<PortalComment[]>([]);
  const [newComment, setNewComment] = useState("");
  const [commentError, setCommentError] = useState<string | null>(null);
  const [approvals, setApprovals] = useState<PortalApproval[]>([]);
  const [respondingId, setRespondingId] = useState<number | null>(null);
  const [responseComment, setResponseComment] = useState("");
  const [approvalError, setApprovalError] = useState<string | null>(null);
  const [history, setHistory] = useState<HistoryEvent[]>([]);

  useEffect(() => {
    if (!isLoading && !session) router.replace("/portal/login");
  }, [isLoading, session, router]);

  useEffect(() => {
    if (!session) return;
    let cancelled = false;
    (async () => {
      try {
        const res = await fetch(`/api/portal/projects/${projectId}`, { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}`);
        if (!res.ok) throw new Error("load failed");
        const body = await res.json();
        if (!cancelled) setProject(body.data as PortalProject);
      } catch {
        if (!cancelled) setLoadError(true);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, [session, projectId]);

  useEffect(() => {
    if (!session || !project) return;
    let cancelled = false;
    (async () => {
      setFilesLoading(true);
      try {
        const res = await fetch(`/api/portal/projects/${projectId}/files?per_page=100`, { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/files?per_page=100`);
        if (res.ok) { const b = await res.json(); if (!cancelled) setFiles(b.data || []); }
      } catch {}
      try {
        const res = await fetch(`/api/portal/projects/${projectId}/comments?per_page=100`, { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/comments?per_page=100`);
        if (res.ok) { const b = await res.json(); if (!cancelled) setComments(b.data || []); }
      } catch {}
      try {
        const res = await fetch(`/api/portal/projects/${projectId}/approvals?per_page=100`, { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/approvals?per_page=100`);
        if (res.ok) { const b = await res.json(); if (!cancelled) setApprovals(b.data || []); }
      } catch {}
      try {
        const res = await fetch(`/api/portal/projects/${projectId}/history?per_page=100`, { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/history?per_page=100`);
        if (res.ok) { const b = await res.json(); if (!cancelled) setHistory(b.data || []); }
      } catch {}
      if (!cancelled) setFilesLoading(false);
    })();
    return () => { cancelled = true; };
  }, [session, project, projectId]);

  const [fileError, setFileError] = useState<string | null>(null);
  const handleUpload = async (file: File) => {
    setFileError(null);
    const fd = new FormData();
    fd.append("file", file);
    try {
      const res = await fetch(`/api/portal/projects/${projectId}/files`, { method: "POST", body: fd });
      expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/files`);
      if (res.ok) {
        const b = await res.json();
        setFiles((prev) => [b.data, ...prev]);
      } else {
        const b = await res.json().catch(() => null);
        setFileError(b?.error?.message || t("uploadFailed"));
      }
    } catch {
      setFileError(t("uploadFailed"));
    }
  };

  const handleDeleteFile = async (fileId: number) => {
    setFileError(null);
    try {
      const res = await fetch(`/api/portal/projects/${projectId}/files/${fileId}`, { method: "DELETE" });
      expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/files/${fileId}`);
      if (res.ok) {
        setFiles((prev) => prev.filter((f) => f.id !== fileId));
      } else {
        const b = await res.json().catch(() => null);
        setFileError(b?.error?.message || t("deleteFailed"));
      }
    } catch {
      setFileError(t("deleteFailed"));
    }
  };

  const handleComment = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newComment.trim()) return;
    setCommentError(null);
    try {
      const res = await fetch(`/api/portal/projects/${projectId}/comments`, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ body: newComment.trim() }),
      });
      expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/comments`);
      if (!res.ok) throw new Error("fail");
      const b = await res.json();
      setComments((prev) => [...prev, b.data]);
      setNewComment("");
    } catch {
      setCommentError(t("loadError"));
    }
  };

  const handleRespond = async (approvalId: number, decision: "approved" | "changes_requested") => {
    setApprovalError(null);
    if (decision === "changes_requested" && !responseComment.trim()) {
      setApprovalError(t("commentRequired"));
      return;
    }
    setRespondingId(approvalId);
    try {
      const res = await fetch(`/api/portal/projects/${projectId}/approvals/${approvalId}/respond`, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ decision, comment: responseComment.trim() || undefined }),
      });
      expireSessionIfUnauthorized("portal", res.status, `/api/portal/projects/${projectId}/approvals/${approvalId}/respond`);
      if (res.status === 422) {
        setApprovalError(t("alreadyResponded"));
        const r = await fetch(`/api/portal/projects/${projectId}/approvals?per_page=100`, { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", r.status, `/api/portal/projects/${projectId}/approvals?per_page=100`);
        if (r.ok) { const b = await r.json(); setApprovals(b.data || []); }
        return;
      }
      if (!res.ok) throw new Error("fail");
      const b = await res.json();
      setApprovals((prev) => prev.map((a) => (a.id === approvalId ? b.data : a)));
      setResponseComment("");
    } catch {
      setApprovalError(t("loadError"));
    } finally {
      setRespondingId(null);
    }
  };

  if (isLoading || !session) return null;

  const milestones = project?.milestones ?? [];
  const tasks = project?.tasks ?? [];
  const doneMilestones = milestones.filter((m) => m.status === "completed").length;
  const progress = Math.max(0, Math.min(100, Math.round(project?.progress_percent ?? 0)));

  return (
    <main className="mx-auto w-full min-w-0 max-w-7xl px-4 pb-14 pt-8 sm:px-6 sm:pt-10 lg:px-8">
      <Link href="/portal" className="inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition-colors hover:text-slate-900">
        <Icon name="chevron-left" className="h-4 w-4" />
        {tp("back")}
      </Link>

      {loadError ? (
        <p className="mt-6 rounded-2xl border border-red-200 bg-red-50/90 px-4 py-3 text-sm text-red-700 backdrop-blur-xl">{tp("loadError")}</p>
      ) : showSkeleton ? (
        <div className="mt-6"><DetailSkeleton /></div>
      ) : !project ? (
        <div className="min-h-[60vh]" />
      ) : (
        <div className="mt-6 space-y-6">
          <PortalGlassCard className="relative min-w-0 overflow-hidden p-6 sm:p-8">
            <div className="pointer-events-none absolute -right-16 -top-24 h-64 w-64 rounded-full bg-emerald-200/30 blur-3xl" />
            <div className="relative flex min-w-0 flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0 flex-1">
                <h1 className="min-w-0 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{project.name}</h1>
                {project.description && (
                  <p className="mt-3 whitespace-pre-line text-sm text-slate-600">{project.description}</p>
                )}
                <div className="mt-4 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600">
                  {project.start_date && <span>{tProject("startDate")}: {project.start_date.slice(0, 10)}</span>}
                  {project.due_date && <span>{tProject("dueDate")}: {project.due_date.slice(0, 10)}</span>}
                </div>
              </div>
              <div className="flex shrink-0 items-center gap-5 self-start sm:flex-col sm:gap-2 sm:self-auto">
                <PortalProgressRing value={progress} />
                <span className="text-xs font-medium uppercase tracking-wide text-slate-600">{tp("progress")}</span>
              </div>
            </div>
            <div className="relative mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
              <div className="min-w-0 rounded-2xl bg-emerald-100/70 px-4 py-3">
                <p className="truncate text-[11px] font-medium uppercase tracking-wide text-slate-600">{tProject("milestones")}</p>
                <p className="mt-1 text-lg font-semibold text-slate-900">{doneMilestones}/{milestones.length}</p>
              </div>
              <div className="min-w-0 rounded-2xl bg-emerald-100/70 px-4 py-3">
                <p className="truncate text-[11px] font-medium uppercase tracking-wide text-slate-600">{tProject("tasks")}</p>
                <p className="mt-1 text-lg font-semibold text-slate-900">{project.tasks_done_count ?? 0}/{project.tasks_count ?? 0}</p>
              </div>
              <div className="min-w-0 rounded-2xl bg-white/80 px-4 py-3">
                <p className="truncate text-[11px] font-medium uppercase tracking-wide text-slate-600">{tp("progress")}</p>
                <p className="mt-1 text-lg font-semibold text-emerald-700">{progress}%</p>
              </div>
              <div className="min-w-0 rounded-2xl bg-white/80 px-4 py-3">
                <p className="truncate text-[11px] font-medium uppercase tracking-wide text-slate-600">{ts("fields.status")}</p>
                <span className={`mt-1 inline-flex whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${statusBadgeClass(project.status)}`}>
                  {ts(`statuses.${project.status}`)}
                </span>
              </div>
            </div>
          </PortalGlassCard>

          <PortalGlassCard className="min-w-0 p-6 sm:p-7">
            <h2 className="text-lg font-semibold text-slate-900">{tProject("milestones")}</h2>
            {milestones.length === 0 ? (
              <p className="mt-3 text-sm text-slate-600">{tProject("noMilestones")}</p>
            ) : (
              <ol className="mt-5">
                {milestones.map((m, i) => {
                  const done = m.status === "completed";
                  const active = m.status === "in_progress";
                  const dotClass = done
                    ? "border-emerald-600 bg-emerald-600"
                    : active
                      ? "border-emerald-500 bg-white"
                      : "border-slate-300 bg-white";
                  return (
                    <li key={m.id} className="relative flex min-w-0 gap-5 pb-6 last:pb-0">
                      {i < milestones.length - 1 && (
                        <span className="absolute bottom-0 left-[9px] top-5 w-px bg-emerald-100" aria-hidden="true" />
                      )}
                      <span className={`relative z-10 mt-1 flex h-[18px] w-[18px] shrink-0 items-center justify-center rounded-full border-2 ${dotClass}`}>
                        {done && <Icon name="check" className="h-3 w-3 text-white" />}
                      </span>
                      <div className="min-w-0 flex-1 rounded-2xl bg-emerald-100/50 px-4 py-3">
                        <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
                          <p className="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{m.name}</p>
                          <span className={`whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${statusBadgeClass(m.status)}`}>
                            {ts(`milestoneStatuses.${m.status}`)}
                          </span>
                        </div>
                        {m.due_date && <p className="mt-1 text-xs text-slate-600">{tProject("dueDate")}: {m.due_date.slice(0, 10)}</p>}
                        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-white/80">
                          <div className="h-full rounded-full bg-emerald-500" style={{ width: `${Math.max(0, Math.min(100, m.progress_percent))}%` }} />
                        </div>
                        <p className="mt-1 text-right text-xs text-slate-600">{m.progress_percent}%</p>
                      </div>
                    </li>
                  );
                })}
              </ol>
            )}
          </PortalGlassCard>

          <PortalGlassCard className="min-w-0 border-emerald-100! bg-white/85! p-6 sm:p-7">
            <h2 className="text-lg font-semibold text-slate-900">{tProject("tasks")}</h2>
            {tasks.length === 0 ? (
              <p className="mt-3 text-sm text-slate-600">{tProject("noTasks")}</p>
            ) : (
              <ul className="mt-4 space-y-2">
                {tasks.map((task) => (
                  <li key={task.id} className="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-xl bg-emerald-100/50 px-4 py-3">
                    <div className="min-w-0">
                      <p className="truncate text-sm font-medium text-slate-900">{task.title}</p>
                      {task.due_date && <p className="mt-1 text-xs text-slate-600">{tProject("dueDate")}: {task.due_date.slice(0, 10)}</p>}
                    </div>
                    <span className={`whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${statusBadgeClass(task.status)}`}>
                      {ts(`taskStatuses.${task.status}`)}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </PortalGlassCard>

          <div className="flex flex-wrap gap-2 border-b border-emerald-100/80">
            {(["files", "discussion", "approvals", "history"] as Tab[]).map((tb) => (
              <button
                key={tb}
                type="button"
                onClick={() => setTab(tb)}
                className={`min-w-[110px] flex-1 rounded-t-lg px-3 py-2 text-sm font-medium transition-colors ${
                  tab === tb ? "bg-emerald-100 text-emerald-700" : "text-slate-500 hover:bg-white/80 hover:text-slate-900"
                }`}
              >
                {t(tb === "files" ? "files" : tb === "discussion" ? "discussion" : tb === "approvals" ? "approvals" : "history")}
              </button>
            ))}
          </div>

          {tab === "files" && (
            <PortalGlassCard className="min-w-0 p-6 sm:p-7">
              <h2 className="text-lg font-semibold text-slate-900">{t("files")}</h2>
              <Dropzone onFile={handleUpload} label={t("upload")} error={fileError} />
              {files.length === 0 ? (
                <p className="mt-4 text-sm text-slate-600">{t("noFiles")}</p>
              ) : (
                <ul className="mt-4 space-y-2">
                  {files.map((f) => (
                    <li key={f.id} className="flex min-w-0 items-start gap-3 rounded-xl bg-emerald-100/50 px-4 py-3">
                      <Icon name={fileIcon(f.original_name, f.mime_type)} className="mt-0.5 h-5 w-5 shrink-0 text-slate-600" />
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium text-slate-900">{f.original_name}</p>
                        {f.uploaded_by && (
                          <p className="mt-1 flex items-center gap-1.5 text-xs text-slate-600">
                            <Avatar name={f.uploaded_by.name} seed={f.uploaded_by.id} className="h-5 w-5 shrink-0 text-[9px]" />
                            <span className="truncate"><span className="font-semibold text-slate-700">{f.uploaded_by.name}</span> · {String(f.created_at).slice(0, 10)}</span>
                          </p>
                        )}
                      </div>
                      <ActionMenu
                        items={[
                          {
                            label: t("download"),
                            icon: "download",
                            onClick: () => { window.location.href = `/api/portal/projects/${projectId}/files/${f.id}/download`; },
                          },
                          ...(f.uploader_kind === "client"
                            ? [{
                                label: t("delete"),
                                icon: "trash-2",
                                danger: true,
                                onClick: () => handleDeleteFile(f.id),
                              }]
                            : []),
                        ]}
                      />
                    </li>
                  ))}
                </ul>
              )}
            </PortalGlassCard>
          )}

          {tab === "discussion" && (
            <PortalGlassCard className="min-w-0 p-6 sm:p-7">
              <h2 className="text-lg font-semibold text-slate-900">{t("discussion")}</h2>
              {comments.length === 0 ? (
                <p className="mt-4 text-sm text-slate-600">{t("noComments")}</p>
              ) : (
                <ul className="mt-4 space-y-3">
                  {comments.map((c) => (
                    <li key={c.id} className={`flex min-w-0 gap-3 rounded-xl px-4 py-3 text-sm ${c.author_kind === "client" ? "bg-emerald-100/70" : "bg-violet-50/60"}`}>
                      <Avatar name={c.author?.name ?? t("unknownAuthor")} seed={c.author_id} className="h-8 w-8 shrink-0 text-xs" />
                      <div className="min-w-0 flex-1">
                        <p className="text-xs font-medium text-slate-600">{c.author?.name ?? t("unknownAuthor")} · {c.created_at.slice(0, 10)}</p>
                        <p className="mt-1 whitespace-pre-wrap text-slate-900">{c.body}</p>
                      </div>
                    </li>
                  ))}
                </ul>
              )}
              <form onSubmit={handleComment} className="mt-5 space-y-2">
                {commentError && <p className="text-sm text-red-700">{commentError}</p>}
                <textarea value={newComment} onChange={(e) => setNewComment(e.target.value)} rows={3} className="w-full rounded-xl border border-emerald-100 bg-white/80 px-3 py-2 text-sm" placeholder={t("comment")} />
                <div className="flex justify-center text-center">
                  <button type="submit" className="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                    <Icon name="send" className="h-4 w-4" />
                    {t("send")}
                  </button>
                </div>
              </form>
            </PortalGlassCard>
          )}

          {tab === "approvals" && (
            <PortalGlassCard className="min-w-0 p-6 sm:p-7">
              <h2 className="text-lg font-semibold text-slate-900">{t("approvals")}</h2>
              {approvalError && <p className="mt-2 text-sm text-red-700">{approvalError}</p>}
              {approvals.length === 0 ? (
                <p className="mt-4 text-sm text-slate-600">{t("noApprovals")}</p>
              ) : (
                <ul className="mt-4 space-y-3">
                  {approvals.map((a) => (
                    <li key={a.id} className="min-w-0 rounded-2xl bg-emerald-100/50 p-4">
                      <div className="flex min-w-0 items-center justify-between gap-2">
                        <p className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-900">{a.title}</p>
                        <span className={`whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${approvalStatusClass(a.status)}`}>{t(`approvalStatuses.${a.status}`)}</span>
                      </div>
                      {a.description && <p className="mt-1 text-sm text-slate-600">{a.description}</p>}
                      {a.status === "pending" && (
                        <div className="mt-3 space-y-2">
                          <textarea value={responseComment} onChange={(e) => setResponseComment(e.target.value)} rows={2} className="w-full rounded-xl border border-emerald-100 bg-white/80 px-3 py-2 text-sm" placeholder={t("comment")} />
                          <div className="flex flex-wrap gap-2">
                            <button type="button" disabled={respondingId === a.id} onClick={() => handleRespond(a.id, "approved")} className="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50">
                              <Icon name="check" className="h-3.5 w-3.5" />
                              {t("approve")}
                            </button>
                            <button type="button" disabled={respondingId === a.id} onClick={() => handleRespond(a.id, "changes_requested")} className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-100 disabled:opacity-50">
                              <Icon name="x" className="h-3.5 w-3.5" />
                              {t("requestChanges")}
                            </button>
                          </div>
                        </div>
                      )}
                      {a.response_comment && a.responded_at && (
                        <div className="mt-3 rounded-xl bg-white/80 px-3 py-2">
                          <div className="flex min-w-0 flex-wrap items-center gap-2">
                            <Icon name="reply" className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                            <Avatar name={a.responded_by?.name ?? "Unknown"} seed={a.responded_by?.id ?? 0} className="h-5 w-5 text-[9px]" />
                            <span className="text-xs font-medium text-slate-700">{a.responded_by?.name ?? "Unknown"}</span>
                            <span className="text-xs text-slate-400">{new Date(String(a.responded_at)).toLocaleString(locale)}</span>
                          </div>
                          <p className="mt-1 text-sm text-slate-600">{a.response_comment}</p>
                        </div>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </PortalGlassCard>
          )}

          {tab === "history" && (
            <PortalGlassCard className="min-w-0 p-6 sm:p-7">
              <h2 className="text-lg font-semibold text-slate-900">{t("history")}</h2>
              {history.length === 0 ? (
                <p className="mt-4 text-sm text-slate-600">{t("noHistory")}</p>
              ) : (
                <ul className="mt-4 space-y-3">
                  {history.map((e, i) => {
                    const d = e as Record<string, unknown>;
                    const actorName = String((d.actor as { name?: string } | null)?.name ?? (d.author as { name?: string } | null)?.name ?? "");
                    const actorId = Number((d.actor as { id?: number } | null)?.id ?? (d.author as { id?: number } | null)?.id ?? 0);
                    const title = String(d.approval_title ?? "");
                    const number = String(d.invoice_number ?? "");
                    const amount = formatMoney(d.amount as string | number, "USD", locale) || String(d.amount ?? "");
                    const decisionRaw = String(d.decision ?? "");
                    const excerpt = String(d.body ?? "").slice(0, 80);
                    const excerptDisplay = String(d.body ?? "").length > 80 ? excerpt + "…" : excerpt;
                    let text = "";
                    switch (String(d.type)) {
                      case "comment":
                        text = t("historyTypes.comment", { actor: actorName, excerpt: excerptDisplay });
                        break;
                      case "approval_requested":
                        text = t("historyTypes.approval_requested", { title });
                        break;
                      case "approval_responded": {
                        const decLabel = decisionRaw === "approved" ? t("historyDecisionApproved") : t("historyDecisionChanges");
                        text = t("historyTypes.approval_responded", { actor: actorName, decision: decLabel, title });
                        break;
                      }
                      case "invoice_issued":
                        text = t("historyTypes.invoice_issued", { number, amount });
                        break;
                      case "invoice_paid":
                        text = t("historyTypes.invoice_paid", { number, amount });
                        break;
                      default:
                        text = String(d.type);
                    }
                    return (
                      <li key={i} className="flex min-w-0 gap-3 rounded-xl bg-emerald-100/50 px-4 py-3 text-sm text-slate-700">
                        <Avatar name={actorName || "?"} seed={actorId} className="h-8 w-8 shrink-0 text-xs" />
                        <div className="min-w-0 flex-1">
                          <p className="text-slate-900">{text}</p>
                          <p className="mt-1 text-xs text-slate-600">{new Date(String(d.occurred_at)).toLocaleString(locale)}</p>
                        </div>
                      </li>
                    );
                  })}
                </ul>
              )}
            </PortalGlassCard>
          )}
        </div>
      )}
    </main>
  );
}
