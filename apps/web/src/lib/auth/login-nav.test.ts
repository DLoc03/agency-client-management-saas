import { describe, expect, it } from "vitest";
import { isPortalAuthPath, isStaffAuthPath, loginNavOptions } from "./login-nav";

describe("loginNavOptions (FIX-049)", () => {
  it("carries the account locale when present", () => {
    expect(loginNavOptions("vi")).toEqual({ locale: "vi" });
    expect(loginNavOptions("en")).toEqual({ locale: "en" });
  });

  it("returns undefined when locale is missing to keep current behavior", () => {
    expect(loginNavOptions(undefined)).toBeUndefined();
  });
});

describe("isStaffAuthPath (FIX-063)", () => {
  it("matches the staff auth pages, including nested segments", () => {
    expect(isStaffAuthPath("/login")).toBe(true);
    expect(isStaffAuthPath("/select-agency")).toBe(true);
    expect(isStaffAuthPath("/accept-invitation")).toBe(true);
    expect(isStaffAuthPath("/accept-invitation/confirm")).toBe(true);
  });

  it("does not match in-app or other-surface paths", () => {
    expect(isStaffAuthPath("/dashboard")).toBe(false);
    expect(isStaffAuthPath("/settings")).toBe(false);
    expect(isStaffAuthPath("/portal/login")).toBe(false);
    expect(isStaffAuthPath("/loginx")).toBe(false);
  });
});

describe("isPortalAuthPath (FIX-063)", () => {
  it("matches the portal auth pages, including nested segments", () => {
    expect(isPortalAuthPath("/portal/login")).toBe(true);
    expect(isPortalAuthPath("/portal/forgot-password")).toBe(true);
    expect(isPortalAuthPath("/portal/reset-password")).toBe(true);
    expect(isPortalAuthPath("/portal/reset-password/some-token")).toBe(true);
    expect(isPortalAuthPath("/portal/accept-invitation")).toBe(true);
  });

  it("does not match protected portal pages or the staff login", () => {
    expect(isPortalAuthPath("/portal")).toBe(false);
    expect(isPortalAuthPath("/portal/invoices")).toBe(false);
    expect(isPortalAuthPath("/portal/account")).toBe(false);
    expect(isPortalAuthPath("/login")).toBe(false);
  });
});