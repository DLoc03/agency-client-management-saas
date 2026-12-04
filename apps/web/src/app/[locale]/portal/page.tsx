"use client";

import { usePortalAuth } from "@/lib/portal-auth";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import { useTranslations } from "next-intl";
import { useEffect, useState } from "react";
import Link from "next/link";
import { PortalGlassCard, PortalProgressRing, portalGlassClass } from "@/components/portal/PortalGlass";
import { Skeleton, useDelayedSkeleton } from "@/components/ui/Skeleton";
import { statusBadgeClass } from "@/lib/status-colors";
import { PortalLanding } from "@/components/portal/PortalLanding";
import { Icon } from "@/components/shell/Icon";
import { normalizeForSearch } from "@/lib/select";

interface DashboardData {
  projects: Array<{ id: number; name: string; status: string; progress_percent?: number; tasks_count?: number; tasks_done_count?: number }>;
  pending_approvals: { count: number; items: Array<{ id: number; project_id: number; project_name: string; title: string; created_at: string }> };
  unpaid_invoices: { count: number; total_due: number };
  recent_files: Array<{ id: number; original_name: string; project_id: number; created_at: string }>;
}

function clampPercent(value: number | undefined): number {
  return Math.max(0, Math.min(100, Math.round(value ?? 0)));
}

function DashboardSkeleton() {
  return (
    <div aria-hidden className="space-y-4 sm:space-y-6">
      <div className="grid gap-3 sm:gap-4 lg:grid-cols-3">
        <div className={`${portalGlassClass} p-4 sm:p-6 lg:col-span-2`}>
          <Skeleton className="h-8 w-56 max-w-full" />
          <Skeleton className="mt-4 h-4 w-72 max-w-full" />
          <Skeleton className="mt-2 h-4 w-60 max-w-full" />
          <div className="mt-6 flex flex-wrap gap-2">
            <Skeleton className="h-6 w-24 rounded-full" />
            <Skeleton className="h-6 w-32 rounded-full" />
          </div>
        </div>
        <div className={`${portalGlassClass} flex items-center justify-between gap-3 sm:gap-4 p-4 sm:p-6`}>
          <div className="space-y-3">
            <Skeleton className="h-4 w-20" />
            <Skeleton className="h-8 w-16" />
            <Skeleton className="h-4 w-28" />
          </div>
          <Skeleton className="h-24 w-24 rounded-full sm:h-32 sm:w-32" />
        </div>
      </div>
      <div className="grid gap-3 sm:gap-4 md:grid-cols-3">
        {Array.from({ length: 3 }).map((_, i) => (
          <div key={i} className={`${portalGlassClass} p-4 sm:p-6`}>
            <Skeleton className="h-5 w-32" />
            <Skeleton className="mt-4 h-7 w-20" />
            <Skeleton className="mt-3 h-3 w-full" />
          </div>
        ))}
      </div>
      <div className={`${portalGlassClass} p-4 sm:p-6`}>
        <Skeleton className="h-5 w-36" />
        <div className="mt-4 grid gap-3 sm:gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <div
              key={i}
              className={`${portalGlassClass} min-w-0 p-4 sm:p-6 ${i === 0 ? "sm:col-span-2 lg:col-span-2" : ""}`}
            >
              <Skeleton className="h-5 w-2/3" />
              <Skeleton className="mt-5 h-2 w-full rounded-full" />
              <Skeleton className="mt-3 h-3 w-20" />
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

export default function PortalDashboardPage() {
  const { session, isLoading } = usePortalAuth();
  const t = useTranslations("Portal");
  const tp = useTranslations("Portal.projects");
  const ts = useTranslations("Projects");

  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState(false);
  const [loading, setLoading] = useState(true);
  const [projectQuery, setProjectQuery] = useState("");
  const showSkeleton = useDelayedSkeleton(loading && !data && !error);

  // FIX-072: no page-level guard here. `/portal` is public (FE-034):
  // no session → <PortalLanding/>, session → overview. A previous
  // `router.replace("/portal/login")` for session-less visitors
  // briefly rendered the landing then kicked guests to login;
  // protection for sub-pages stays with middleware + PortalAuthProvider.
  useEffect(() => {
    if (!session) return;
    let cancelled = false;
    (async () => {
      try {
        const res = await fetch("/api/portal/dashboard", { headers: { Accept: "application/json" } });
        expireSessionIfUnauthorized("portal", res.status, "/api/portal/dashboard");
        if (!res.ok) throw new Error("fail");
        const body = await res.json();
        if (!cancelled) setData(body.data as DashboardData);
      } catch {
        if (!cancelled) setError(true);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, [session]);

  if (isLoading) return null;
  if (!session) return <PortalLanding />;

  const projects = data?.projects ?? [];
  const normalizedQuery = normalizeForSearch(projectQuery);
  const filteredProjects = normalizedQuery
    ? projects.filter((p) => normalizeForSearch(p.name).includes(normalizedQuery))
    : projects;
  const overallProgress = projects.length
    ? Math.round(projects.reduce((sum, p) => sum + clampPercent(p.progress_percent), 0) / projects.length)
    : 0;
  const activeProjects = projects.filter((p) => p.status === "in_progress").length;
  const doneTasks = projects.reduce((sum, p) => sum + (p.tasks_done_count ?? 0), 0);
  const totalTasks = projects.reduce((sum, p) => sum + (p.tasks_count ?? 0), 0);

  return (
    <main className="mx-auto w-full min-w-0 max-w-7xl px-4 pb-14 pt-8 sm:px-6 sm:pt-10 lg:px-8">
      {error && (
        <p className="mb-5 rounded-2xl border border-red-200 bg-red-50/90 px-4 py-3 text-sm text-red-700 backdrop-blur-xl">{tp("loadError")}</p>
      )}

      {showSkeleton ? (
        <DashboardSkeleton />
      ) : !data ? (
        <div className="min-h-[60vh]" />
      ) : (
        <div className="space-y-4 sm:space-y-6">
          <div className="grid gap-3 sm:gap-4 lg:grid-cols-3">
            <PortalGlassCard className="relative min-w-0 overflow-hidden p-4 sm:p-6 lg:col-span-2">
              <div className="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-emerald-200/30 blur-3xl" />
              <div className="relative min-w-0">
                <h1 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{t("dashboard.title")}</h1>
                <p className="mt-3 text-sm font-medium text-emerald-700">{t("dashboard.welcome", { name: session.client.name })}</p>
                <p className="mt-1 text-sm text-slate-600">{t("dashboard.agency", { agency: session.agency.name })}</p>
                <p className="mt-1 text-xs text-slate-600">{t("dashboard.clientId", { id: session.client.id })}</p>
                <div className="mt-6 flex flex-wrap gap-2">
                  <span className="whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50/80 px-3 py-1 text-xs font-medium text-emerald-700">
                    {activeProjects} · {t("login.tileProjectsTitle")}
                  </span>
                  <span className="whitespace-nowrap rounded-full border border-white/70 bg-white/80 px-3 py-1 text-xs font-medium text-slate-600">
                    {t("login.tileTasksTitle")}
                  </span>
                </div>
              </div>
            </PortalGlassCard>

            <PortalGlassCard className="flex w-full min-w-0 flex-col gap-3 sm:gap-4 p-4 sm:p-6 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0">
                <p className="text-xs font-medium uppercase tracking-wide text-slate-600">{tp("progress")}</p>
                <p className="mt-2 text-sm text-slate-600">{tp("tasksDone", { done: doneTasks, total: totalTasks })}</p>
                <p className="mt-3 text-xs text-emerald-700">{overallProgress}%</p>
              </div>
              <PortalProgressRing value={overallProgress} />
            </PortalGlassCard>
          </div>

          <div className="grid gap-3 sm:gap-4 md:grid-cols-3">
              {data.pending_approvals.count > 0 && (
                <PortalGlassCard className="min-w-0 p-4 sm:p-6">
                  <div className="flex items-center justify-between gap-3">
                    <h2 className="min-w-0 truncate text-base font-semibold text-slate-900">{t("pendingApprovals")}</h2>
                    <span className="whitespace-nowrap rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800">{data.pending_approvals.count}</span>
                  </div>
                  <ul className="mt-3 min-w-0 space-y-2">
                    {data.pending_approvals.items.map((a) => (
                      <li key={a.id} className="min-w-0">
                        <Link href={`/portal/projects/${a.project_id}`} className="line-clamp-2 text-sm font-medium text-emerald-700 hover:underline">
                          {a.project_name} — {a.title}
                        </Link>
                      </li>
                    ))}
                  </ul>
                </PortalGlassCard>
              )}

              <PortalGlassCard className="min-w-0 p-4 sm:p-6">
                <h2 className="truncate text-base font-semibold text-slate-900">{t("login.tileInvoicesTitle")}</h2>
                {data.unpaid_invoices.count > 0 ? (
                  <>
                    <p className="mt-3 text-sm text-slate-600">
                      {data.unpaid_invoices.count} · {data.unpaid_invoices.total_due}
                    </p>
                    <Link href="/portal/invoices" className="mt-3 inline-block text-sm font-medium text-emerald-700 hover:underline">
                      {t("viewAll")}
                    </Link>
                  </>
                ) : (
                  <>
                    <p className="mt-3 text-sm text-slate-600">{t("noUnpaidInvoices")}</p>
                    <Link href="/portal/invoices" className="mt-3 inline-block text-sm font-medium text-emerald-700 hover:underline">
                      {t("viewAll")}
                    </Link>
                  </>
                )}
              </PortalGlassCard>

              {data.recent_files.length > 0 && (
                <PortalGlassCard className="min-w-0 p-4 sm:p-6">
                  <h2 className="truncate text-base font-semibold text-slate-900">{t("recentFiles")}</h2>
                  <ul className="mt-3 min-w-0 space-y-1">
                    {data.recent_files.map((f) => (
                      <li key={f.id} className="truncate text-sm text-slate-700">{f.original_name}</li>
                    ))}
                  </ul>
                </PortalGlassCard>
              )}
            </div>

          <PortalGlassCard className="min-w-0 p-4 sm:p-6">
            <h2 className="text-lg font-semibold text-slate-900">{tp("title")}</h2>
            {projects.length === 0 ? (
              <div className="mt-4 rounded-2xl bg-emerald-100/60 px-5 py-10 text-center">
                <p className="text-sm font-medium text-slate-700">{tp("empty")}</p>
                <p className="mt-1 text-xs text-slate-600">{tp("emptyHint")}</p>
              </div>
            ) : (
              <>
                <div className="mt-3">
                  <input
                    type="search"
                    value={projectQuery}
                    onChange={(e) => setProjectQuery(e.target.value)}
                    placeholder={tp("searchPlaceholder")}
                    aria-label={tp("searchPlaceholder")}
                    className="h-10 w-full max-w-md rounded-xl border border-slate-200 bg-white/80 px-3 text-sm text-slate-900 placeholder:text-slate-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/40"
                  />
                </div>
                {filteredProjects.length === 0 ? (
                  <div className="mt-4 rounded-2xl bg-emerald-100/60 px-5 py-10 text-center">
                    <p className="text-sm font-medium text-slate-700">{tp("searchEmpty")}</p>
                    <button
                      type="button"
                      onClick={() => setProjectQuery("")}
                      className="mt-3 inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-sm font-semibold text-emerald-800 transition-colors hover:bg-emerald-50"
                    >
                      <Icon name="x" className="h-4 w-4" />
                      {tp("clearSearch")}
                    </button>
                  </div>
                ) : (
                  <div className="mt-4 grid gap-3 sm:gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {filteredProjects.map((p, i) => {
                      const progress = clampPercent(p.progress_percent);
                      const featured = i === 0 || i % 5 === 3;
                      return (
                        <Link
                          key={p.id}
                          href={`/portal/projects/${p.id}`}
                          className={`${portalGlassClass} group min-w-0 p-4 sm:p-6 transition duration-200 hover:-translate-y-0.5 hover:border-emerald-200 hover:bg-white/85 hover:shadow-[0_24px_60px_-28px_rgba(6,95,70,0.55)] ${featured ? "sm:col-span-2 lg:col-span-2" : ""}`}
                        >
                          <div className="flex min-w-0 items-start justify-between gap-3">
                            <h3 className={`min-w-0 flex-1 truncate font-semibold text-slate-900 ${featured ? "text-lg sm:text-xl" : "text-base"}`}>{p.name}</h3>
                            <span className={`whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${statusBadgeClass(p.status)}`}>
                              {ts(`statuses.${p.status}`)}
                            </span>
                          </div>
                          <div className="mt-6 flex min-w-0 items-end gap-3">
                            <div className="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-emerald-100/70">
                              <div className="h-full rounded-full bg-emerald-500 transition-all" style={{ width: `${progress}%` }} />
                            </div>
                            <span className="shrink-0 text-sm font-semibold text-emerald-700">{progress}%</span>
                          </div>
                          {(p.tasks_count ?? 0) > 0 && (
                            <p className="mt-3 truncate text-xs text-slate-600">
                              {tp("tasksDone", { done: p.tasks_done_count ?? 0, total: p.tasks_count ?? 0 })}
                            </p>
                          )}
                        </Link>
                      );
                    })}
                  </div>
                )}
              </>
            )}
          </PortalGlassCard>
        </div>
      )}
    </main>
  );
}
