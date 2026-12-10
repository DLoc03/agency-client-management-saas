import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  clientPlatformLogin,
  clientPlatformLogout,
  lockPlatformAgency,
  unlockPlatformAgency,
} from "./api";

describe("Platform Console API helpers", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("clientPlatformLogin returns session on success", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({
        data: {
          platform_user: {
            id: 1,
            name: "Root",
            email: "root@system",
            role: "super_admin",
            permissions: ["platform.agencies.view", "platform.agencies.create"],
          },
        },
      }),
    } as Response);
    const result = await clientPlatformLogin({ email: "root@system", password: "password8" }, "en");
    expect(result.success).toBe(true);
    if (result.success) {
      expect(result.session.platformUser.email).toBe("root@system");
      expect(result.session.platformUser.role).toBe("super_admin");
      expect(result.session.platformUser.permissions).toContain("platform.agencies.view");
    }
    expect(fetch).toHaveBeenCalledWith("/api/platform/auth/login", expect.objectContaining({ method: "POST" }));
  });

  it("clientPlatformLogin maps 401 to INVALID_CREDENTIALS", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 401,
      json: async () => ({ error: { code: "INVALID_CREDENTIALS", message: "bad" } }),
    } as Response);
    const result = await clientPlatformLogin({ email: "x", password: "y" }, "en");
    expect(result.success).toBe(false);
    if (!result.success) expect(result.code).toBe("INVALID_CREDENTIALS");
  });

  it("clientPlatformLogin maps disabled account to ACCOUNT_DISABLED", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 403,
      json: async () => ({ error: { code: "ACCOUNT_DISABLED", message: "disabled" } }),
    } as Response);
    const result = await clientPlatformLogin({ email: "x", password: "y" }, "en");
    expect(result.success).toBe(false);
    if (!result.success) expect(result.code).toBe("ACCOUNT_DISABLED");
  });

  it("clientPlatformLogout calls logout endpoint", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({}) } as Response);
    await clientPlatformLogout();
    expect(fetch).toHaveBeenCalledWith("/api/platform/auth/logout", expect.objectContaining({ method: "POST" }));
  });

  it("lockPlatformAgency throws with code on failure", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 404,
      json: async () => ({ error: { code: "NOT_FOUND", message: "missing" } }),
    } as Response);
    await expect(lockPlatformAgency(999)).rejects.toMatchObject({ code: "NOT_FOUND", status: 404 });
  });

  it("unlockPlatformAgency succeeds", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: { id: 1, name: "A", slug: "a", base_currency: "USD", timezone: "UTC", is_locked: false, locked_at: null, locked_by: null, created_at: null, counters: { staff_members: 0, clients: 0, projects: 0, invoices: 0 } } }),
    } as Response);
    const res = await unlockPlatformAgency(1);
    expect(res.is_locked).toBe(false);
  });
});
