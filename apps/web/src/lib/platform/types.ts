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
  /** FE-053: profile picture presence. */
  has_avatar?: boolean;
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
  /** FIX-091: soft-deleted agencies stay listed, flagged. */
  is_deleted?: boolean;
  deleted_at?: string | null;
  locked_at: string | null;
  locked_by: number | null;
  created_at: string | null;
  counters: PlatformAgencyCounters;
  owner?: PlatformAgencyOwnerSummary | null;
}

/* ---------- deep agency detail (SA-2, BE-024, contract §5.2) ---------- */

export interface PlatformAgencyLockedBy {
  id: number;
  name: string | null;
  email: string | null;
}

export interface PlatformAgencyDetailOwner {
  user_id: number;
  membership_id: number;
  name: string;
  email: string;
  is_active: boolean;
}

export interface PlatformAgencyStaffMember {
  membership_id: number;
  user_id: number;
  name: string;
  email: string;
  roles: string[];
  is_active: boolean;
  last_login_at: string | null;
}

export interface PlatformAgencyClientMembership {
  membership_id: number;
  user_id: number;
  name: string;
  email: string;
  client: { id: number; name: string } | null;
  is_active: boolean;
  last_login_at: string | null;
}

export interface PlatformAgencyRecentProject {
  id: number;
  name: string;
  status: string;
  client: { id: number; name: string } | null;
  start_date: string | null;
  due_date: string | null;
  created_at: string | null;
}

export interface PlatformAgencyRecentInvoice {
  id: number;
  number: string;
  status: string;
  total: string;
  currency: string;
  client: { id: number; name: string } | null;
  issue_date: string | null;
  due_date: string | null;
  paid_at: string | null;
  created_at: string | null;
}

export interface PlatformAgencyBrandStatus {
  brand_color: string | null;
  has_logo: boolean;
}

export interface PlatformAgencyPaymentStatus {
  details_configured: boolean;
  qr_configured: boolean;
}

/**
 * Deep detail shape: the base agency resource with `locked_by` resolved to
 * the platform account object, plus the operations summary. List/overview
 * keep the raw `locked_by` id on {@link PlatformAgency}.
 */
export interface PlatformAgencyDetail extends Omit<PlatformAgency, "locked_by" | "owner"> {
  locked_by: PlatformAgencyLockedBy | null;
  owner: PlatformAgencyDetailOwner | null;
  staff_members: PlatformAgencyStaffMember[];
  client_memberships: PlatformAgencyClientMembership[];
  recent_projects: PlatformAgencyRecentProject[];
  recent_invoices: PlatformAgencyRecentInvoice[];
  brand: PlatformAgencyBrandStatus;
  payment: PlatformAgencyPaymentStatus;
}

/** Basic edit payload (DEC-040 D6): any subset; slug is immutable. */
export interface PlatformAgencyUpdatePayload {
  name?: string;
  base_currency?: string;
  timezone?: string;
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

/* ---------- cross-agency users + platform accounts (SA-4, BE-027, §5.5) ---------- */

export type PlatformDirectoryUserStatus =
  | "active"
  | "deactivated"
  | "agency_deleted"
  | "no_active_membership";

export interface PlatformDirectoryUser {
  id: number;
  name: string;
  email: string;
  locale: string | null;
  is_active: boolean;
  /** FIX-091: derived directory status (see PlatformIdentityResource). */
  platform_status: PlatformDirectoryUserStatus;
  last_login_at: string | null;
  created_at: string | null;
  memberships_count: number;
  active_memberships_count: number;
  /** FIX-091: memberships in soft-deleted agencies, for the label. */
  deleted_agency_memberships_count?: number;
}

export interface PlatformUserMembership {
  membership_id: number;
  kind: "staff" | "client" | string;
  agency: {
    id: number;
    name: string;
    slug: string;
    is_locked: boolean;
    is_deleted: boolean;
  } | null;
  client: { id: number; name: string } | null;
  roles: string[];
  is_active: boolean;
  deactivated_at: string | null;
  deactivated_by: number | null;
}

export interface PlatformDirectoryUserDetail extends PlatformDirectoryUser {
  memberships: PlatformUserMembership[];
}

export interface PlatformAccount {
  id: number;
  name: string;
  email: string;
  role: PlatformRole;
  is_active: boolean;
  is_current: boolean;
  created_at: string | null;
  updated_at: string | null;
}

export interface PlatformAccountCreatePayload {
  name: string;
  email: string;
  password: string;
  role: PlatformRole;
}

export interface PlatformAccountUpdatePayload {
  name?: string;
  role?: PlatformRole;
}

export const PLATFORM_AUDIT_ACTIONS = [
  "agency.created",
  "agency.updated",
  "agency.locked",
  "agency.unlocked",
  "agency.deleted",
  "user.deactivated",
  "user.reactivated",
  "account.created",
  "account.updated",
  "account.deactivated",
  "account.reactivated",
] as const;

export type PlatformAuditAction = (typeof PLATFORM_AUDIT_ACTIONS)[number];

export interface PlatformAuditActor {
  id: number | null;
  name: string | null;
  email: string | null;
  role: string | null;
}

export interface PlatformAuditTarget {
  type: string;
  id: number | null;
  label: string | null;
}

export interface PlatformAuditChange {
  from: unknown;
  to: unknown;
}

export interface PlatformAuditLog {
  id: number;
  actor: PlatformAuditActor;
  action: string;
  target: PlatformAuditTarget;
  metadata: {
    changes?: Record<string, PlatformAuditChange>;
    [key: string]: unknown;
  } | null;
  ip_address: string | null;
  created_at: string | null;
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
