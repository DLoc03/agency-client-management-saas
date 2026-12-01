import { describe, expect, it, vi } from "vitest";
import {
  expireSessionIfUnauthorized,
  notifySessionExpired,
  shouldExpireSession,
  subscribeSessionExpired,
} from "./session-expired";

describe("shouldExpireSession (FIX-069)", () => {
  it("expires on a 401 from the surface's own data routes", () => {
    expect(shouldExpireSession("staff", 401, "/api/clients")).toBe(true);
    expect(shouldExpireSession("staff", 401, "/api/projects/3/tasks")).toBe(true);
    expect(shouldExpireSession("portal", 401, "/api/portal/invoices")).toBe(true);
    expect(shouldExpireSession("super-admin", 401, "/api/super-admin/agencies")).toBe(true);
  });

  it("never expires on non-401 statuses", () => {
    expect(shouldExpireSession("staff", 403, "/api/clients")).toBe(false);
    expect(shouldExpireSession("staff", 422, "/api/clients")).toBe(false);
    expect(shouldExpireSession("staff", 500, "/api/clients")).toBe(false);
    expect(shouldExpireSession("portal", 403, "/api/portal/invoices")).toBe(false);
    expect(shouldExpireSession("super-admin", 404, "/api/super-admin/agencies")).toBe(false);
  });

  it("keeps the surfaces strictly isolated", () => {
    expect(shouldExpireSession("staff", 401, "/api/portal/invoices")).toBe(false);
    expect(shouldExpireSession("staff", 401, "/api/super-admin/agencies")).toBe(false);
    expect(shouldExpireSession("portal", 401, "/api/clients")).toBe(false);
    expect(shouldExpireSession("super-admin", 401, "/api/clients")).toBe(false);
  });

  it("excludes auth-flow paths whose 401 is not a dead session", () => {
    // Bad credentials on the login forms.
    expect(shouldExpireSession("staff", 401, "/api/auth/login")).toBe(false);
    expect(shouldExpireSession("portal", 401, "/api/portal/auth/login")).toBe(false);
    expect(shouldExpireSession("super-admin", 401, "/api/super-admin/auth/login")).toBe(false);
    // Selection token expiry is not a session expiry.
    expect(shouldExpireSession("staff", 401, "/api/auth/select-agency")).toBe(false);
    // Invitation-token 401s (FIX-024) must not nuke a real session.
    expect(shouldExpireSession("staff", 401, "/api/invitations/preview?token=x")).toBe(false);
    expect(shouldExpireSession("staff", 401, "/api/invitations/accept")).toBe(false);
    expect(shouldExpireSession("portal", 401, "/api/portal/invitations/preview?token=x")).toBe(false);
    expect(shouldExpireSession("portal", 401, "/api/portal/invitations/accept")).toBe(false);
    // Password-reset flow endpoints are session-less by design.
    expect(shouldExpireSession("portal", 401, "/api/portal/auth/forgot-password")).toBe(false);
    expect(shouldExpireSession("portal", 401, "/api/portal/auth/reset-password")).toBe(false);
  });

  it("still expires on session-bound auth routes (profile, change-password, me)", () => {
    expect(shouldExpireSession("staff", 401, "/api/auth/profile")).toBe(true);
    expect(shouldExpireSession("staff", 401, "/api/auth/change-password")).toBe(true);
    expect(shouldExpireSession("portal", 401, "/api/portal/auth/profile")).toBe(true);
    expect(shouldExpireSession("super-admin", 401, "/api/super-admin/auth/change-password")).toBe(true);
  });
});

describe("session-expired bus (FIX-069)", () => {
  it("notifies only the matching surface's subscribers", () => {
    const staff = vi.fn();
    const portal = vi.fn();
    const offStaff = subscribeSessionExpired("staff", staff);
    const offPortal = subscribeSessionExpired("portal", portal);

    notifySessionExpired("staff");
    expect(staff).toHaveBeenCalledTimes(1);
    expect(portal).not.toHaveBeenCalled();

    offStaff();
    offPortal();
  });

  it("stops notifying after unsubscribe", () => {
    const handler = vi.fn();
    const off = subscribeSessionExpired("portal", handler);
    notifySessionExpired("portal");
    off();
    notifySessionExpired("portal");
    expect(handler).toHaveBeenCalledTimes(1);
  });

  it("expireSessionIfUnauthorized fires only when the decision is positive", () => {
    const handler = vi.fn();
    const off = subscribeSessionExpired("super-admin", handler);

    expireSessionIfUnauthorized("super-admin", 403, "/api/super-admin/agencies");
    expect(handler).not.toHaveBeenCalled();

    expireSessionIfUnauthorized("super-admin", 401, "/api/super-admin/agencies");
    expect(handler).toHaveBeenCalledTimes(1);

    off();
  });
});
