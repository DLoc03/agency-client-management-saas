/**
 * Platform Console auth + agency management types — FE-040 (DEC-040)
 */

export const PLATFORM_TOKEN_STORAGE_KEY = "platform_token";

export type PlatformRole = "super_admin" | "platform_admin" | "customer_service";

export interface PlatformUser {
  id: number;
  name: string;
  email: string;
  role: PlatformRole;
  permissions: string[];
}

export interface PlatformLoginRequest {
  email: string;
  password: string;
}

export interface PlatformLoginResponse {
  data: {
    token: string;
    platform_user: PlatformUser;
  };
}

export interface PlatformMeResponse {
  data: PlatformUser;
}

export interface PlatformChangePasswordRequest {
  current_password: string;
  new_password: string;
}

export interface PlatformAgencyCounters {
  staff_members: number;
  clients: number;
  projects: number;
  invoices: number;
}

export interface PlatformAgencyOwnerSummary {
  user_id: number;
  membership_id: number;
  name: string;
  email: string;
}

export interface PlatformAgency {
  id: number;
  name: string;
  slug: string;
  base_currency: string;
  timezone: string;
  is_locked: boolean;
  locked_at: string | null;
  locked_by: number | null;
  created_at: string | null;
  counters: PlatformAgencyCounters;
  owner?: PlatformAgencyOwnerSummary | null;
}

export interface PlatformOverviewMetrics {
  agencies_total: number;
  agencies_locked: number;
  users_total: number;
  staff_memberships_active: number;
  client_memberships_active: number;
  projects_total: number;
  invoices_total: number;
  agencies_created_last_30_days: number;
}

export interface PlatformOverview {
  metrics: PlatformOverviewMetrics;
  recent_agencies: PlatformAgency[];
  locked_agencies: PlatformAgency[];
}

export interface PlatformPaginated<T> {
  data: T[];
  meta?: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface PlatformSession {
  platformUser: PlatformUser;
}

export interface ApiErrorPayload {
  code: string;
  message: string;
  details?: Record<string, string[]> | null;
}

export interface ApiErrorResponse {
  error: ApiErrorPayload;
}
