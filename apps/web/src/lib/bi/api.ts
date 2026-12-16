import type {
  CashFlow,
  ClientProfitability,
  DataQuality,
  DrillExpenseRow,
  DrillInvoiceRow,
  DrillPaymentRow,
  DrillTimeEntryRow,
  ProjectProfitability,
  ReceivablesAging,
} from "./types";
import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";

async function request<T>(path: string): Promise<T> {
  const res = await fetch(path, { headers: { Accept: "application/json" } });
  expireSessionIfUnauthorized("staff", res.status, path);
  const body = await res.json().catch(() => null);
  if (!res.ok) {
    const err = new Error(
      body?.error?.message || `Request failed (${res.status})`,
    ) as Error & { code?: string; status?: number };
    err.code = body?.error?.code;
    err.status = res.status;
    throw err;
  }
  return body as T;
}

export type BiPeriodParams = { from?: string; to?: string };

function qs(params: Record<string, string | number | undefined>): string {
  const search = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== "") search.set(key, String(value));
  });
  const text = search.toString();
  return text ? `?${text}` : "";
}

export async function getProjectProfitability(
  params: BiPeriodParams & { sort?: string } = {},
) {
  const res = await request<{ data: ProjectProfitability }>(
    `/api/bi/profitability/projects${qs(params)}`,
  );
  return res.data;
}

export async function getClientProfitability(params: BiPeriodParams = {}) {
  const res = await request<{ data: ClientProfitability }>(
    `/api/bi/profitability/clients${qs(params)}`,
  );
  return res.data;
}

export async function getCashFlow(params: BiPeriodParams = {}) {
  const res = await request<{ data: CashFlow }>(`/api/bi/cash-flow${qs(params)}`);
  return res.data;
}

export async function getReceivablesAging() {
  const res = await request<{ data: ReceivablesAging }>(
    "/api/bi/receivables/aging",
  );
  return res.data;
}

export async function getDataQuality(params: BiPeriodParams = {}) {
  const res = await request<{ data: DataQuality }>(
    `/api/bi/data-quality${qs(params)}`,
  );
  return res.data;
}

export type DrillInvoicesParams = BiPeriodParams & {
  kind: "draft" | "overdue" | "issued";
  bucket?: string;
  project_id?: number;
  client_id?: number;
};

export async function getDrillInvoices(params: DrillInvoicesParams) {
  const res = await request<{
    data: { currency: string | null; rows: DrillInvoiceRow[]; total: string };
  }>(`/api/bi/drill-down/invoices${qs(params)}`);
  return res.data;
}

export async function getDrillPayments(
  params: BiPeriodParams & { project_id?: number; client_id?: number } = {},
) {
  const res = await request<{
    data: { currency: string | null; rows: DrillPaymentRow[]; total: string };
  }>(`/api/bi/drill-down/payments${qs(params)}`);
  return res.data;
}

export async function getDrillTimeEntries(
  params: BiPeriodParams & { project_id: number },
) {
  const res = await request<{
    data: {
      currency: string | null;
      rows: DrillTimeEntryRow[];
      total_cost: string;
      missing_snapshot_minutes: number;
    };
  }>(`/api/bi/drill-down/time-entries${qs(params)}`);
  return res.data;
}

export async function getDrillExpenses(
  params: BiPeriodParams & { project_id: number },
) {
  const res = await request<{
    data: { currency: string | null; rows: DrillExpenseRow[] };
  }>(`/api/bi/drill-down/expenses${qs(params)}`);
  return res.data;
}

/** CSV export URLs (same query + permission as the screen, DEC-044). */
export function biExportUrl(
  kind: "projects" | "clients" | "cashFlow" | "aging",
  params: BiPeriodParams & { sort?: string; locale: string },
): string {
  const path =
    kind === "projects"
      ? "/api/bi/profitability/projects/export"
      : kind === "clients"
        ? "/api/bi/profitability/clients/export"
        : kind === "cashFlow"
          ? "/api/bi/cash-flow/export"
          : "/api/bi/receivables/aging/export";
  const { from, to, sort, locale } = params;
  return `${path}${qs(kind === "aging" ? { locale } : { from, to, sort, locale })}`;
}

/** Percent with sign for delta chips; null stays null (no fake 0%). */
export function formatDeltaPercent(
  value: number | null | undefined,
  locale: string,
): string | null {
  if (value === null || value === undefined) return null;
  const formatted = new Intl.NumberFormat(locale, {
    minimumFractionDigits: 0,
    maximumFractionDigits: 1,
  }).format(Math.abs(value));
  if (value > 0) return `+${formatted}%`;
  if (value < 0) return `−${formatted}%`;
  return `${formatted}%`;
}

export function formatPercent(
  value: number | null | undefined,
  locale: string,
): string | null {
  if (value === null || value === undefined) return null;
  return `${new Intl.NumberFormat(locale, {
    minimumFractionDigits: 0,
    maximumFractionDigits: 1,
  }).format(value)}%`;
}

/** Minutes as "11h 50m" (same reading as the time screens). */
export function formatMinutes(minutes: number): string {
  const sign = minutes < 0 ? "−" : "";
  const abs = Math.abs(Math.round(minutes));
  const hours = Math.floor(abs / 60);
  const rest = abs % 60;
  if (hours === 0) return `${sign}${rest}m`;
  return rest === 0 ? `${sign}${hours}h` : `${sign}${hours}h ${rest}m`;
}
