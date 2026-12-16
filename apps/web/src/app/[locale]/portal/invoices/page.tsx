"use client";

import { useEffect, useState } from "react";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";
import { Link } from "@/i18n/routing";
import { usePortalAuth } from "@/lib/portal-auth";
import { useTranslations, useLocale } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { HelpHint } from "@/components/ui/HelpHint";
import { statusBadgeClass } from "@/lib/status-colors";
import { formatMoney } from "@/lib/currency";
import {
  downloadPortalInvoicePdf,
  isInvoiceDownloadable,
} from "@/lib/portal-invoices/pdf";

type InvoiceFilter = "" | "unpaid" | "overdue" | "paid";

const INVOICE_FILTERS: Array<{ value: InvoiceFilter; key: string }> = [
  { value: "", key: "filters.all" },
  { value: "unpaid", key: "filters.unpaid" },
  { value: "overdue", key: "filters.overdue" },
  { value: "paid", key: "filters.paid" },
];

export default function PortalInvoicesPage() {
  const { session, isLoading } = usePortalAuth();
  const locale = useLocale();
  const t = useTranslations("Portal.invoices");
  const c = useTranslations("Common");
  const currency = session?.agency?.name ? "USD" : "USD";

  const [invoices, setInvoices] = useState<Array<{
    id: number;
    number: string;
    client: { id: number; name: string };
    project: { id: number; name: string } | null;
    status: string;
    stored_status: string;
    total: string | number;
    balance_due: string | number;
    due_date: string | null;
  }>>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(false);
  const [statusFilter, setStatusFilter] = useState<InvoiceFilter>("");
  const [downloadingId, setDownloadingId] = useState<number | null>(null);
  const [downloadError, setDownloadError] = useState(false);

  const fmtMoney = (value: string | number | null | undefined) =>
    formatMoney(value, "USD", locale) || "0";

  const fmtDate = (value: string | null | undefined) => {
    if (!value) return "—";
    try {
      return new Date(value).toLocaleDateString(locale);
    } catch {
      return value;
    }
  };

  useEffect(() => {
    if (!session) return;
    let cancelled = false;
    (async () => {
      try {
        const params = new URLSearchParams({ per_page: "100" });
        if (statusFilter) params.set("status", statusFilter);
        const path = `/api/portal/invoices?${params.toString()}`;
        const res = await fetch(path, {
          headers: { Accept: "application/json" },
        });
        expireSessionIfUnauthorized("portal", res.status, path);
        if (!res.ok) throw new Error("load failed");
        const body = await res.json();
        if (!cancelled) {
          setInvoices(Array.isArray(body.data) ? body.data : []);
          setError(false);
        }
      } catch {
        if (!cancelled) setError(true);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [session, statusFilter]);

  const handleDownload = async (invoice: { id: number; number: string }) => {
    setDownloadError(false);
    setDownloadingId(invoice.id);
    try {
      await downloadPortalInvoicePdf(invoice.id, invoice.number);
    } catch {
      setDownloadError(true);
    } finally {
      setDownloadingId(null);
    }
  };

  if (isLoading || loading) return null;

  return (
    <main className="mx-auto w-full min-w-0 max-w-7xl px-4 pt-4 pb-10 sm:px-6 lg:px-8">
      <div className="rounded-card bg-white p-4 shadow-soft sm:p-6">
        <div className="flex flex-col gap-1 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <div className="flex min-w-0 items-center gap-2">
              <h1 className="text-2xl font-bold tracking-tight text-slate-900">
                {t("title")}
              </h1>
              <HelpHint topic="portalInvoices" variant="portal" />
            </div>
            <p className="mt-1 text-base text-slate-700">
              {t("subtitle", {
                name: session?.client?.name ?? "",
                agency: session?.agency?.name ?? "",
              })}
            </p>
          </div>
        </div>

        <div
          className="mt-4 flex flex-wrap gap-2"
          role="group"
          aria-label={t("filters.label")}
        >
          {INVOICE_FILTERS.map((filter) => {
            const active = statusFilter === filter.value;
            return (
              <button
                key={filter.value || "all"}
                type="button"
                aria-pressed={active}
                onClick={() => setStatusFilter(filter.value)}
                className={`whitespace-nowrap rounded-full px-3 py-1.5 text-sm font-medium transition-colors ${
                  active
                    ? "bg-[var(--brand)] text-[var(--brand-on)]"
                    : "bg-slate-100 text-slate-600 hover:bg-[var(--brand-tint)] hover:text-[var(--brand-ink)]"
                }`}
              >
                {t(filter.key)}
              </button>
            );
          })}
        </div>

        {downloadError && (
          <p role="alert" className="mt-4 text-sm font-medium text-red-600">
            {t("downloadError")}
          </p>
        )}

        {error ? (
          <p className="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
            {t("loadError")}
          </p>
        ) : invoices.length === 0 ? (
          <div className="my-10 flex flex-col items-center justify-center text-center">
            <Icon name="receipt" className="mb-4 h-12 w-12 text-[var(--brand-ink)]" />
            <p className="text-sm font-medium text-slate-700">
              {statusFilter ? t("filters.empty") : t("empty")}
            </p>
            <p className="mt-1 max-w-md text-sm text-slate-500">
              {t("emptyHint")}
            </p>
          </div>
        ) : (
          <ul className="mt-4 space-y-3">
            {invoices.map((invoice) => {
              const downloadable = isInvoiceDownloadable(invoice.status);
              return (
                <li
                  key={invoice.id}
                  className="flex items-stretch rounded-card bg-slate-50 transition hover:bg-[var(--brand-tint)]"
                >
                  <Link
                    href={`/portal/invoices/${invoice.id}`}
                    className="min-w-0 flex-1 p-4"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <div className="font-medium text-slate-900">
                          {invoice.number}
                        </div>
                        {invoice.project && (
                          <p className="text-xs text-slate-500 truncate max-w-[200px]">
                            {invoice.project.name}
                          </p>
                        )}
                      </div>
                      <div className="flex items-end gap-2">
                        <div className="text-right">
                          <div className="font-semibold text-slate-900">
                            {fmtMoney(invoice.total)}
                          </div>
                          <div className="text-xs text-slate-500">
                            {t("fields.balanceDue")}: {fmtMoney(invoice.balance_due)}
                          </div>
                        </div>
                        <span
                          className={`inline-flex shrink-0 items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ${statusBadgeClass(invoice.status)}`}
                        >
                          {t(`statuses.${invoice.status}`)}
                        </span>
                      </div>
                    </div>
                    <div className="mt-3 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                      <span>{t("fields.dueDate")}: {fmtDate(invoice.due_date)}</span>
                      <span>
                        {t("fields.balanceDue")}:{" "}
                        <span className="font-semibold text-slate-900">
                          {fmtMoney(invoice.balance_due)}
                        </span>
                      </span>
                    </div>
                  </Link>
                  {downloadable && (
                    <div className="flex items-center pr-3">
                      <button
                        type="button"
                        onClick={() => handleDownload(invoice)}
                        disabled={downloadingId === invoice.id}
                        aria-label={t("actions.downloadPdf")}
                        title={t("actions.downloadPdf")}
                        className="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-white text-slate-600 shadow-soft-sm transition-colors hover:text-[var(--brand-ink)] disabled:opacity-50"
                      >
                        <Icon name="download" className="h-4 w-4" />
                      </button>
                    </div>
                  )}
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </main>
  );
}
