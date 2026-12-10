"use client";

import { useEffect, useState } from "react";
import { usePlatformAuth } from "@/lib/platform";
import { useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { statusBadgeClass } from "@/lib/status-colors";
import { getPlatformAgency, lockPlatformAgency, unlockPlatformAgency } from "@/lib/platform";
import type { PlatformAgency } from "@/lib/platform";

export default function PlatformAgencyDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { session, hasPermission } = usePlatformAuth();
  const router = useRouter();
  const t = useTranslations("Platform.agency");
  const confirmAction = useConfirm();

  const [id, setId] = useState<number | null>(null);
  const [agency, setAgency] = useState<PlatformAgency | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [acting, setActing] = useState(false);

  const canLock = hasPermission("platform.agencies.lock");

  useEffect(() => {
    params.then((p) => setId(Number(p.id)));
  }, [params]);

  const load = async (agencyId: number) => {
    setLoading(true);
    setError(null);
    try {
      const data = await getPlatformAgency(agencyId);
      setAgency(data);
    } catch (e) {
      const err = e as Error & { code?: string };
      setError(err.code === "FORBIDDEN" ? t("errors.forbidden") : t("errors.loadFailed"));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (session && id !== null) load(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [session, id]);

  const handleToggleLock = async () => {
    if (!agency) return;
    const message = agency.is_locked ? t("confirmUnlock") : t("confirmLock");
    const title = agency.is_locked ? t("confirmUnlockTitle") : t("confirmLockTitle");
    const confirmLabel = agency.is_locked ? t("actions.unlock") : t("actions.lock");
    if (!(await confirmAction(message, { intent: "revoke", title, confirmLabel }))) return;
    setActing(true);
    setActionError(null);
    try {
      const updated = agency.is_locked
        ? await unlockPlatformAgency(agency.id)
        : await lockPlatformAgency(agency.id);
      setAgency(updated);
    } catch (e) {
      const err = e as Error & { code?: string };
      setActionError(err.code === "FORBIDDEN" ? t("errors.forbidden") : t("errors.actionFailed"));
    } finally {
      setActing(false);
    }
  };

  if (loading && !agency) {
    return <div className="mx-auto max-w-4xl px-6 py-8 text-slate-500">{t("loading")}</div>;
  }
  if (error) {
    return (
      <div className="mx-auto max-w-4xl px-6 py-8">
        <button type="button" onClick={() => router.push("/platform/agencies")} className="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900">
          <Icon name="chevron-left" className="h-4 w-4" /> {t("back")}
        </button>
        <div role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>
      </div>
    );
  }
  if (!agency) return null;

  return (
    <div className="mx-auto w-full max-w-4xl px-6 py-8">
      <button type="button" onClick={() => router.push("/platform/agencies")} className="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900">
        <Icon name="chevron-left" className="h-4 w-4" /> {t("back")}
      </button>
      <div className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <div className="flex items-start justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-slate-900">{agency.name}</h1>
            <p className="text-sm text-slate-500">{agency.slug}</p>
          </div>
          <span className={`whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ${statusBadgeClass(agency.is_locked ? "inactive" : "active")}`}>
            {agency.is_locked ? t("statuses.locked") : t("statuses.active")}
          </span>
        </div>

        <dl className="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <dt className="text-xs font-semibold uppercase text-slate-500">{t("fields.baseCurrency")}</dt>
            <dd className="mt-1 text-sm text-slate-900">{agency.base_currency}</dd>
          </div>
          <div>
            <dt className="text-xs font-semibold uppercase text-slate-500">{t("fields.timezone")}</dt>
            <dd className="mt-1 text-sm text-slate-900">{agency.timezone}</dd>
          </div>
          <div>
            <dt className="text-xs font-semibold uppercase text-slate-500">{t("fields.createdAt")}</dt>
            <dd className="mt-1 text-sm text-slate-900">{agency.created_at ? new Date(agency.created_at).toLocaleString() : "-"}</dd>
          </div>
          {agency.is_locked && (
            <>
              <div>
                <dt className="text-xs font-semibold uppercase text-slate-500">{t("fields.lockedBy")}</dt>
                <dd className="mt-1 text-sm text-slate-900">{agency.locked_by ?? "-"}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase text-slate-500">{t("fields.lockedAt")}</dt>
                <dd className="mt-1 text-sm text-slate-900">{agency.locked_at ? new Date(agency.locked_at).toLocaleString() : "-"}</dd>
              </div>
            </>
          )}
        </dl>

        <div className="mt-6">
          <h2 className="text-sm font-semibold text-slate-900">{t("countersTitle")}</h2>
          <div className="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
            {[
              { label: t("counters.staff"), value: agency.counters.staff_members },
              { label: t("counters.clients"), value: agency.counters.clients },
              { label: t("counters.projects"), value: agency.counters.projects },
              { label: t("counters.invoices"), value: agency.counters.invoices },
            ].map((c) => (
              <div key={c.label} className="rounded-md border border-slate-200 bg-slate-50 p-3 text-center">
                <div className="text-2xl font-bold tabular-nums text-slate-900">{c.value}</div>
                <div className="text-xs text-slate-500">{c.label}</div>
              </div>
            ))}
          </div>
        </div>

        {canLock && (
          <div className="mt-6">
            <button
              type="button"
              disabled={acting}
              onClick={handleToggleLock}
              className={[
                "inline-flex items-center gap-2 rounded-md border px-4 py-2 text-sm font-semibold transition",
                agency.is_locked
                  ? "border-green-300 bg-green-50 text-green-800 hover:bg-green-100"
                  : "border-red-300 bg-red-50 text-red-800 hover:bg-red-100",
              ].join(" ")}
            >
              <Icon name={agency.is_locked ? "rotate-ccw" : "shield-alert"} className="h-4 w-4" />
              {acting ? t("acting") : agency.is_locked ? t("actions.unlock") : t("actions.lock")}
            </button>
            {actionError && (
              <p role="alert" className="mt-2 text-sm text-red-700">{actionError}</p>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
