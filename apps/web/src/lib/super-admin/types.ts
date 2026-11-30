/**
 * Super Admin auth + agency management types — FE-027
 */

export const SUPER_ADMIN_TOKEN_STORAGE_KEY = "super_admin_token";

export interface SuperAdmin {
  id: number;
  name: string;
  email: string;
}

export interface SuperAdminLoginRequest {
  email: string;
  password: string;
}

export interface SuperAdminLoginResponse {
  data: {
    token: string;
    super_admin: SuperAdmin;
  };
}

export interface SuperAdminMeResponse {
  data: SuperAdmin;
}

export interface SuperAdminChangePasswordRequest {
  current_password: string;
  new_password: string;
}

export interface SuperAdminAgencyCounters {
  staff_members: number;
  clients: number;
  projects: number;
  invoices: number;
}

export interface SuperAdminAgencyOwnerSummary {
  user_id: number;
  membership_id: number;
  name: string;
  email: string;
}

export interface SuperAdminAgency {
  id: number;
  name: string;
  slug: string;
  base_currency: string;
  timezone: string;
  is_locked: boolean;
  locked_at: string | null;
  locked_by: number | null;
  created_at: string | null;
  counters: SuperAdminAgencyCounters;
  owner?: SuperAdminAgencyOwnerSummary | null;
}

export interface SuperAdminPaginated<T> {
  data: T[];
  meta?: { current_page: number; last_page: number; per_page: number; total: number };
}

export interface SuperAdminSession {
  superAdmin: SuperAdmin;
}

export type SuperAdminLoginResult =
  | { success: true; session: SuperAdminSession }
  | { success: false; code: string; message?: string; details?: Record<string, string[]> | null };

export type SuperAdminSessionResult =
  | { success: true; session: SuperAdminSession }
  | { success: false; code: string; message?: string };

export interface ApiErrorPayload {
  code: string;
  message: string;
  details?: Record<string, string[]> | null;
}

export interface ApiErrorResponse {
  error: ApiErrorPayload;
}
