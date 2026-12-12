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
