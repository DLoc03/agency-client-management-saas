"use client";

import { useEffect, useState } from "react";
import { useSuperAdminAuth } from "@/lib/super-admin";
import { useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { DataTable, DataTableSkeleton } from "@/components/ui/DataTable";
import { Pagination } from "@/components/ui/Pagination";
import { SkeletonCardGrid, useDelayedSkeleton } from "@/components/ui/Skeleton";
import { statusBadgeClass } from "@/lib/status-colors";
import { listSuperAdminAgenciesPage } from "@/lib/super-admin";
import type { SuperAdminAgency } from "@/lib/super-admin";

export default function SuperAdminAgenciesPage() {
  const { session } = useSuperAdminAuth();
  const router = useRouter();
  const t = useTranslations("SuperAdmin.agencies");
  const tc = useTranslations("Common");

  const [agencies, setAgencies] = useState<SuperAdminAgency[]>([]);
  const [loading, setLoading] = useState(true);
  const [hasLoaded, setHasLoaded] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(15);
  const [total, setTotal] = useState(0);
  const [lastPage, setLastPage] = useState(1);

  const load = async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await listSuperAdminAgenciesPage({ page, per_page: perPage });
      setAgencies(res.data || []);
      setTotal(res.meta?.total ?? res.data?.length ?? 0);
      setLastPage(res.meta?.last_page ?? 1);
      setHasLoaded(true);
    } catch (e) {
      setError(t("errors.loadFailed"));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (session) load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [session, page, perPage]);

  useEffect(() => {
    if (page > lastPage) setPage(lastPage);
  }, [page, lastPage]);

  const showSkeleton = useDelayedSkeleton(loading && !hasLoaded);
  const refetching = loading && hasLoaded;

  return (
    <div className="mx-auto w-full max-w-6xl px-6 py-8">
      <div className="mb-6 flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight">{t("title")}</h1>
          <p className="text-sm text-muted-foreground">{t("subtitle")}</p>
        </div>
        <button
          type="button"
          onClick={() => router.push("/super-admin/agencies/new")}
          className="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:opacity-90"
        >
          <Icon name="plus" className="h-4 w-4" /> {t("actions.create")}
        </button>
      </div>

      {error && (
        <div role="alert" className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
          {error}
        </div>
      )}

      <div className="min-h-[320px]">
        {loading && !hasLoaded ? (
          showSkeleton ? (
            <>
              <div className="hidden lg:block">
                <DataTableSkeleton columns={["w-[24%]", "w-[16%]", "w-[12%]", "w-[30%]", "w-[18%]"]} />
              </div>
              <div className="lg:hidden">
                <SkeletonCardGrid variant="xl3" />
              </div>
            </>
          ) : (
            <div className="min-h-[240px]" />
          )
        ) : agencies.length === 0 ? (
          <div className="flex min-h-[240px] flex-col items-center justify-center rounded-lg border border-dashed border-border bg-card/50 p-8 text-center">
            <Icon name="building-2" className="mb-3 h-8 w-8 text-muted-foreground" />
            <h3 className="text-base font-semibold">{t("empty.title")}</h3>
            <p className="mt-1 max-w-md text-sm text-muted-foreground">{t("empty.description")}</p>
          </div>
        ) : (
          <div aria-busy={refetching} className={refetching ? "pointer-events-none opacity-60 transition-opacity" : undefined}>
            <div className="hidden lg:block">
              <DataTable
                columns={[
                  { key: "name", header: t("fields.name"), width: "w-[24%]", render: (a) => <span className="truncate font-medium">{a.name}</span> },
                  { key: "slug", header: t("fields.slug"), width: "w-[16%]", render: (a) => <span className="truncate">{a.slug}</span> },
                  {
                    key: "status",
                    header: t("fields.status"),
                    width: "w-[12%]",
                    render: (a) => (
                      <span className={`whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${statusBadgeClass(a.is_locked ? "inactive" : "active")}`}>
                        {a.is_locked ? t("statuses.locked") : t("statuses.active")}
                      </span>
                    ),
                  },
                  {
                    key: "counters",
                    header: t("fields.counters"),
                    width: "w-[30%]",
                    render: (a) => (
                      <span className="text-xs text-muted-foreground">
                        {t("countersInline", {
                          staff: a.counters.staff_members,
                          clients: a.counters.clients,
                          projects: a.counters.projects,
                          invoices: a.counters.invoices,
                        })}
                      </span>
                    ),
                  },
                  { key: "created", header: t("fields.createdAt"), width: "w-[18%]", render: (a) => <span className="truncate">{a.created_at ? new Date(a.created_at).toLocaleDateString() : "—"}</span> },
                ]}
                rows={agencies}
                rowKey={(a) => a.id}
                onRowClick={(a) => router.push(`/super-admin/agencies/${a.id}`)}
              />
            </div>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 lg:hidden">
              {agencies.map((a) => (
                <div
                  key={a.id}
                  onClick={() => router.push(`/super-admin/agencies/${a.id}`)}
                  className="flex cursor-pointer flex-col gap-3 rounded-lg border border-border bg-card p-5 transition-shadow hover:shadow-md"
                >
                  <div className="flex items-start justify-between gap-2">
                    <span className="font-semibold">{a.name}</span>
                    <span className={`whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium ${statusBadgeClass(a.is_locked ? "inactive" : "active")}`}>
                      {a.is_locked ? t("statuses.locked") : t("statuses.active")}
                    </span>
                  </div>
                  <p className="text-xs text-muted-foreground">{a.slug}</p>
                  <p className="text-xs text-muted-foreground">
                    {t("countersInline", { staff: a.counters.staff_members, clients: a.counters.clients, projects: a.counters.projects, invoices: a.counters.invoices })}
                  </p>
                </div>
              ))}
            </div>
          </div>
        )}
      </div>

      {!loading || hasLoaded ? (
        <Pagination
          page={page}
          perPage={perPage}
          total={total}
          lastPage={lastPage}
          onPageChange={setPage}
          onPerPageChange={(n) => { setPerPage(n); setPage(1); }}
        />
      ) : null}
    </div>
  );
}
