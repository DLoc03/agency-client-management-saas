import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  clientSuperAdminLogin,
  clientSuperAdminLogout,
  lockSuperAdminAgency,
  unlockSuperAdminAgency,
} from "./api";

describe("Super Admin API helpers", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("clientSuperAdminLogin returns session on success", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: { super_admin: { id: 1, name: "Root", email: "root@system" } } }),
    } as Response);
    const result = await clientSuperAdminLogin({ email: "root@system", password: "password8" }, "en");
    expect(result.success).toBe(true);
    if (result.success) {
      expect(result.session.superAdmin.email).toBe("root@system");
    }
    expect(fetch).toHaveBeenCalledWith("/api/super-admin/auth/login", expect.objectContaining({ method: "POST" }));
  });

  it("clientSuperAdminLogin maps 401 to INVALID_CREDENTIALS", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 401,
      json: async () => ({ error: { code: "INVALID_CREDENTIALS", message: "bad" } }),
    } as Response);
    const result = await clientSuperAdminLogin({ email: "x", password: "y" }, "en");
    expect(result.success).toBe(false);
    if (!result.success) expect(result.code).toBe("INVALID_CREDENTIALS");
  });

  it("clientSuperAdminLogout calls logout endpoint", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({ ok: true, status: 200, json: async () => ({}) } as Response);
    await clientSuperAdminLogout();
    expect(fetch).toHaveBeenCalledWith("/api/super-admin/auth/logout", expect.objectContaining({ method: "POST" }));
  });

  it("lockSuperAdminAgency throws with code on failure", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 404,
      json: async () => ({ error: { code: "NOT_FOUND", message: "missing" } }),
    } as Response);
    await expect(lockSuperAdminAgency(999)).rejects.toMatchObject({ code: "NOT_FOUND", status: 404 });
  });

  it("unlockSuperAdminAgency succeeds", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: { id: 1, name: "A", slug: "a", base_currency: "USD", timezone: "UTC", is_locked: false, locked_at: null, locked_by: null, created_at: null, counters: { staff_members: 0, clients: 0, projects: 0, invoices: 0 } } }),
    } as Response);
    const res = await unlockSuperAdminAgency(1);
    expect(res.is_locked).toBe(false);
  });
});
