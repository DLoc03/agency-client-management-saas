/**
 * Client Portal Auth Types — FE-003, real-API wiring FE-013
 * Derived from docs/AUTH_CONTRACT.md §3 (Portal) & DEC-008
 *
 * The portal token lives only in an httpOnly cookie set by the BFF
 * (same pattern as the internal app, FE-004) — it never reaches
 * client-side storage or JavaScript-readable cookies.
 */

export const PORTAL_TOKEN_STORAGE_KEY = "portal_token";

export interface PortalLoginRequest {
  email: string;
  password: string;
}

export interface PortalClient {
  id: number;
  client_id: number | null;
  name: string;
  email: string;
  locale: "en" | "vi";
  /** ISO-8601 timestamp of the identity's last sign-in; null when never recorded (DEC-035 D7). */
  last_login_at?: string | null;
  /** FE-052: profile picture exists (streamed via /api/portal/auth/avatar). */
  has_avatar?: boolean;
}

export interface PortalAgency {
  id: number;
  name: string;
  slug: string;
  /** BE-021: white-label branding from the viewed agency — the
   *  brand colour hex (null → Portal default) and whether a logo
   *  image exists (streamed via /api/portal/agency-logo). */
  brand_color?: string | null;
  has_logo?: boolean;
}

/** Membership block riding login / `me` / profile payloads (DEC-035 D2). */
export interface PortalMembership {
  id: number;
  kind: string;
  agency: PortalAgency & { base_currency?: string; timezone?: string };
  /** Client company this membership belongs to (client kind); read client name from here, never a top-level client_id. */
  client: { id: number; name: string } | null;
  roles: string[];
  job_title: string | null;
  phone: string | null;
}

/**
 * One client membership of the signed-in identity, as returned by
 * GET /api/portal/auth/memberships (FE-038) — the agency switcher in
 * the Portal header lists these; the switch control only appears when
 * the identity holds two or more.
 */
export interface PortalAgencyMembership {
  id: number;
  kind: string;
  agency: PortalAgency & { base_currency?: string; timezone?: string };
  client: { id: number; name: string } | null;
}

/** Raw backend response of POST /api/v1/portal/auth/login (server-side only). */
export interface PortalLoginResponse {
  data: {
    token: string;
    client: PortalClient;
    agency: PortalAgency;
    membership?: PortalMembership | null;
  };
}

export interface PortalMeResponse {
  data: {
    client: PortalClient;
    agency: PortalAgency;
    membership?: PortalMembership | null;
  };
}

export interface PortalForgotPasswordRequest {
  email: string;
}

export interface PortalResetPasswordRequest {
  token: string;
  email: string;
  password: string;
}

/**
 * FIX-024 (DEC-030): raw backend outcome when the identity exists but
 * holds no active client membership yet while a client invitation is
 * pending — an invitation-scoped token instead of a Portal session.
 * The token lives in the shared httpOnly invitation_token cookie (see
 * lib/auth/types) and is useful only for POST /invitations/accept.
 */
export interface PortalBackendInvitationOnly {
  invitation_only: true;
  token: string;
  identity: PortalClient;
  invitation: {
    kind: string;
    agency: { id: number; name: string };
  };
}

/** Client-side session: identity only, the token stays in the BFF cookie. */
export interface PortalAuthSession {
  client: PortalClient;
  agency: PortalAgency;
  /** Membership block from login / `me` (DEC-035 D2); client company name lives at membership.client.name. */
  membership?: PortalMembership | null;
}

export type PortalLoginResult =
  | { success: true; session: PortalAuthSession }
  | {
      success: true;
      invitationOnly: true;
      invitation: PortalBackendInvitationOnly["invitation"];
    }
  | { success: false; code: string; message?: string };

export type PortalResetResult =
  | { success: true; message: string }
  | { success: false; code: string; message?: string };

export interface PortalProject {
  id: number;
  name: string;
  description: string | null;
  status: string;
  /** BE-021: the agency-side contact for this project (display
   *  name only), null while no manager is assigned. */
  project_manager?: { id: number; name: string } | null;
  start_date: string | null;
  due_date: string | null;
  tasks_count?: number;
  tasks_done_count?: number;
  progress_percent?: number;
  milestones?: {
    id: number;
    name: string;
    due_date: string | null;
    status: string;
    progress_percent: number;
  }[];
  tasks?: {
    id: number;
    title: string;
    status: string;
    priority: string;
    due_date: string | null;
    completed_at: string | null;
  }[];
}
