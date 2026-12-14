export interface TimeEntry {
  id: number;
  membership_id: number;
  member: { id: number; name: string; email: string } | null;
  project: { id: number; name: string } | null;
  task: { id: number; title: string } | null;
  started_at: string;
  ended_at: string;
  duration_minutes: number;
  billable: boolean;
  note: string | null;
  source: string;
  billed: boolean;
  edited_by: number | null;
  edited_at: string | null;
  original_started_at: string | null;
  original_ended_at: string | null;
  original_duration_minutes: number | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface TimeEntryTotals {
  total_minutes: number;
  billable_minutes: number;
  non_billable_minutes: number;
}

export interface TimeEntryPage {
  data: TimeEntry[];
  totals?: TimeEntryTotals;
  meta?: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface TimeEntryPayload {
  project_id: number;
  task_id: number | null;
  started_at: string;
  ended_at: string;
  billable: boolean;
  note: string | null;
}

/** RC-2 (BE-029): member hourly rates — Owner-only payload. */
export interface MemberRate {
  membership_id: number;
  user_id: number;
  name: string;
  email: string;
  roles: string[];
  cost_rate: number | null;
  billable_rate: number | null;
  weekly_capacity_minutes: number;
}

export interface MemberRatesResponse {
  data: MemberRate[];
  currency: string;
}

export interface MemberRatePayload {
  cost_rate?: number | null;
  billable_rate?: number | null;
  weekly_capacity_minutes?: number;
}

export type CapacityStatus = "available" | "busy" | "overloaded";

export interface CapacityRow {
  membership_id: number;
  user_id: number;
  name: string;
  email: string;
  roles: string[];
  weekly_capacity_minutes: number;
  logged_minutes: number;
  remaining_estimate_minutes: number;
  committed_minutes: number;
  utilization_percent: number | null;
  status: CapacityStatus;
}

export interface CapacityResponse {
  data: CapacityRow[];
  week: { start: string; end: string; timezone: string };
}

/** RC-3 (BE-030): project expenses + profitability. */
export type ExpenseKind = "pass_through" | "internal";
export type ExpenseCategory =
  | "domain"
  | "hosting"
  | "stock"
  | "printing"
  | "outsourcing"
  | "other";

export interface ProjectExpense {
  id: number;
  project_id: number;
  membership_id: number;
  recorded_by: { id: number; name: string; email: string } | null;
  kind: ExpenseKind;
  category: ExpenseCategory;
  description: string;
  /** Decimal strings from the API, e.g. "120.00". */
  amount: string;
  currency: string;
  converted_amount: string;
  markup_percent: string;
  spent_on: string;
  has_receipt: boolean;
  receipt_name: string | null;
  billed: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface ProjectExpenseTotals {
  pass_through_total: string;
  internal_total: string;
}

export interface ProjectExpensePage {
  data: ProjectExpense[];
  totals?: ProjectExpenseTotals;
  meta?: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface ProjectExpensePayload {
  kind: ExpenseKind;
  category: ExpenseCategory;
  description: string;
  amount: number;
  currency: string;
  converted_amount?: number | null;
  markup_percent?: number | null;
  spent_on: string;
}

export interface ProfitabilityHours {
  total_minutes: number;
  billable_minutes: number;
  non_billable_minutes: number;
  estimated_minutes: number;
  by_member: {
    membership_id: number;
    name: string | null;
    minutes: number;
    billable_minutes: number;
  }[];
  by_task: {
    task_id: number;
    title: string;
    estimated_minutes: number | null;
    logged_minutes: number;
  }[];
}

export interface ProfitabilityMoney {
  budget: string | null;
  invoiced_total: string;
  collected_total: string;
  time_cost: string;
  time_cost_missing_rate_minutes: number;
  time_cost_missing_rate_entries: number;
  internal_expenses_total: string;
  total_cost: string;
  profit_vs_invoiced: string;
  profit_vs_collected: string;
  margin_percent_vs_invoiced: number | null;
  cost_vs_budget_percent: number | null;
  pass_through: {
    spent_total: string;
    billed_total: string;
    unbilled_total: string;
  };
}

export interface ProjectProfitability {
  project: { id: number; name: string };
  currency: string;
  hours: ProfitabilityHours;
  /** Present only for the Owner (projects.profitability.view). */
  money?: ProfitabilityMoney;
}

/** RC-4 (BE-031): time-to-billing preview + draft generation. */
export interface UnbilledTimeEntry {
  id: number;
  task_id: number | null;
  task_title: string | null;
  started_at: string;
  duration_minutes: number;
}

export interface UnbilledTimeGroup {
  membership_id: number;
  member_name: string | null;
  /** Decimal strings from the API, e.g. "150000.00". */
  billable_rate: string;
  minutes: number;
  hours: string;
  amount: string;
  entry_ids: number[];
  entries: UnbilledTimeEntry[];
}

export interface UnbilledMissingRateEntry {
  id: number;
  membership_id: number;
  member_name: string | null;
  task_id: number | null;
  started_at: string;
  duration_minutes: number;
}

export interface UnbilledExpense {
  id: number;
  category: ExpenseCategory;
  description: string;
  spent_on: string;
  converted_amount: string;
  markup_percent: string;
  billable_amount: string;
}

export interface UnbilledPreview {
  project_id: number;
  client: { id: number; name: string | null };
  currency: string;
  time_groups: UnbilledTimeGroup[];
  missing_rate_entries: UnbilledMissingRateEntry[];
  expenses: UnbilledExpense[];
  totals: { time_amount: string; expense_amount: string; total: string };
}

export interface GenerateDraftInvoicePayload {
  time_entry_ids: number[];
  expense_ids: number[];
  issue_date?: string;
  due_date?: string;
  tax_rate?: number;
  notes?: string;
}
