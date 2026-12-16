/**
 * BI-1 Profitability & Cash Flow payloads (BE-040, DEC-044;
 * docs/BI_CONTRACT.md). Money arrives as decimal strings in the agency
 * base currency; margin/delta percents are numbers or null (null when
 * the base is zero — never render null as 0%).
 */
export type DraftBacklog = {
  count: number;
  total: string;
  oldest_created_at: string | null;
  oldest_age_days: number | null;
};

export type ProfitFigures = {
  revenue: string;
  draft_total: string;
  time_cost: string;
  missing_snapshot_minutes: number;
  missing_snapshot_entries: number;
  internal_expenses: string;
  pass_through_total: string;
  pass_through_markup: string;
  profit: string;
  margin_percent: number | null;
  collected: string;
  has_manual_conversion?: boolean;
};

export type ProjectProfitRow = ProfitFigures & {
  project_id: number;
  project_name: string;
  client_id: number | null;
  client_name: string | null;
  status: string;
  lifetime: ProfitFigures;
};

export type ClientProfitRow = Omit<ProfitFigures, "has_manual_conversion"> & {
  client_id: number | null;
  client_name: string | null;
  project_count: number;
  revenue_share_percent: number | null;
};

export type ProjectProfitability = {
  currency: string | null;
  from: string;
  to: string;
  previous_from: string;
  previous_to: string;
  rows: ProjectProfitRow[];
  totals: ProfitFigures;
  previous_totals: ProfitFigures;
  delta_percent: {
    revenue: number | null;
    profit: number | null;
    collected: number | null;
  };
  draft_backlog: DraftBacklog;
};

export type ClientProfitability = {
  currency: string | null;
  from: string;
  to: string;
  rows: ClientProfitRow[];
  totals: ProfitFigures;
  previous_totals: ProfitFigures;
};

export type CashFlowMonth = {
  month: string;
  issued: string;
  collected: string;
  draft: string;
};

export type CashFlowTotals = {
  issued: string;
  collected: string;
  draft: string;
  collection_rate_percent: number | null;
};

export type CashFlow = {
  currency: string | null;
  from: string;
  to: string;
  months: CashFlowMonth[];
  totals: CashFlowTotals;
  previous_totals: CashFlowTotals;
  delta_percent: { issued: number | null; collected: number | null };
  draft_backlog: DraftBacklog;
};

export type AgingBucketKey = "1_30" | "31_60" | "61_90" | "over_90";

export type ReceivablesAging = {
  currency: string | null;
  outstanding_total: string;
  not_yet_due_total: string;
  aging: Array<{
    bucket: AgingBucketKey;
    amount: string;
    invoice_count: number;
  }>;
  draft_backlog: DraftBacklog;
};

export type DataQuality = {
  currency: string | null;
  from: string;
  to: string;
  snapshot_coverage_percent: number | null;
  missing_snapshot_minutes: number;
  missing_snapshot_entries: number;
  unbilled_billable_minutes: number;
  unbilled_billable_entries: number;
  unbilled_estimated_value: string;
  unbilled_missing_rate_minutes: number;
  active_projects_missing_estimate: number;
  projects_with_cost_no_invoice: number;
  manual_conversion_expenses: number;
  draft_backlog: DraftBacklog;
};

export type DrillInvoiceRow = {
  id: number;
  number: string;
  status: string;
  client_id: number | null;
  client_name: string | null;
  project_id: number | null;
  project_name: string | null;
  issue_date: string | null;
  due_date: string | null;
  total: string;
  paid_total: string;
  balance_due: string;
  days_overdue: number;
};

export type DrillPaymentRow = {
  id: number;
  invoice_id: number;
  invoice_number: string | null;
  paid_on: string | null;
  amount: string;
  method: string | null;
};

export type DrillTimeEntryRow = {
  id: number;
  member_name: string | null;
  started_at: string | null;
  duration_minutes: number;
  billable: boolean;
  cost_rate_snapshot: string | null;
  cost: string | null;
};

export type DrillExpenseRow = {
  id: number;
  kind: string;
  category: string;
  description: string | null;
  spent_on: string | null;
  amount: string;
  currency: string;
  converted_amount: string;
  markup_percent: number;
  markup_amount: string;
};
