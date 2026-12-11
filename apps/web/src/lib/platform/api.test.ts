import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  clientPlatformLogin,
  createPlatformAccount,
  deactivatePlatformAccount,
  deactivatePlatformUser,
  listPlatformAccountsPage,
  listPlatformUsersPage,
  clientPlatformLogout,
  deletePlatformAgency,
  getPlatformAgency,
  getPlatformOverview,
  listPlatformAuditLogsPage,
  lockPlatformAgency,
  unlockPlatformAgency,
  updatePlatformAgency,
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

  it("getPlatformOverview returns metrics and agency lists", async () => {
    const agency = {
      id: 12,
      name: "Acme",
      slug: "acme",
      base_currency: "VND",
      timezone: "Asia/Ho_Chi_Minh",
      is_locked: false,
      locked_at: null,
      locked_by: null,
      created_at: "2026-12-10T00:00:00.000000Z",
      counters: { staff_members: 1, clients: 0, projects: 0, invoices: 0 },
    };
    const overview = {
      metrics: {
        agencies_total: 12,
        agencies_locked: 1,
        users_total: 40,
        staff_memberships_active: 25,
        client_memberships_active: 9,
        projects_total: 30,
        invoices_total: 55,
        agencies_created_last_30_days: 3,
      },
      recent_agencies: [agency],
      locked_agencies: [],
    };
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: overview }),
    } as Response);

    const res = await getPlatformOverview();
    expect(res).toEqual(overview);
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/overview",
      expect.objectContaining({ headers: expect.objectContaining({ Accept: "application/json" }) })
    );
  });

  it("listPlatformAuditLogsPage returns paginated rows with filters", async () => {
    const payload = {
      data: [
        {
          id: 42,
          actor: { id: 3, name: "Paula Platform", email: "paula@platform.test", role: "platform_admin" },
          action: "agency.updated",
          target: { type: "agency", id: 12, label: "audited-co" },
          metadata: { changes: { name: { from: "Old Name", to: "New Name" } } },
          ip_address: "127.0.0.1",
          created_at: "2026-12-11T02:00:00.000000Z",
        },
      ],
      meta: { total: 1, per_page: 15, current_page: 1, last_page: 1 },
    };
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => payload,
    } as Response);

    const res = await listPlatformAuditLogsPage({ page: 1, per_page: 15, action: "agency.updated" });
    expect(res).toEqual(payload);
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/audit-logs?page=1&per_page=15&action=agency.updated",
      expect.objectContaining({ headers: expect.objectContaining({ Accept: "application/json" }) })
    );
  });

  it("listPlatformAuditLogsPage throws FORBIDDEN for customer service", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 403,
      json: async () => ({ error: { code: "FORBIDDEN", message: "forbidden" } }),
    } as Response);
    await expect(listPlatformAuditLogsPage()).rejects.toMatchObject({ code: "FORBIDDEN", status: 403 });
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/audit-logs",
      expect.objectContaining({ headers: expect.objectContaining({ Accept: "application/json" }) })
    );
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

  it("getPlatformAgency returns the deep detail shape", async () => {
    const detail = {
      id: 12,
      name: "Acme",
      slug: "acme",
      base_currency: "VND",
      timezone: "Asia/Ho_Chi_Minh",
      is_locked: true,
      locked_at: "2026-12-10T00:00:00.000000Z",
      locked_by: { id: 3, name: "Lena Locker", email: "lena@platform.test" },
      created_at: "2026-12-01T00:00:00.000000Z",
      counters: { staff_members: 2, clients: 1, projects: 6, invoices: 6 },
      owner: { user_id: 7, membership_id: 9, name: "Olive Owner", email: "owner@acme.test", is_active: true },
      staff_members: [],
      client_memberships: [],
      recent_projects: [],
      recent_invoices: [],
      brand: { brand_color: "#0E7C66", has_logo: true },
      payment: { details_configured: true, qr_configured: false },
    };
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: detail }),
    } as Response);
    const res = await getPlatformAgency(12);
    expect(res.locked_by?.name).toBe("Lena Locker");
    expect(res.owner?.email).toBe("owner@acme.test");
    expect(res.brand.has_logo).toBe(true);
    expect(fetch).toHaveBeenCalledWith("/api/platform/agencies/12", expect.anything());
  });

  it("updatePlatformAgency PATCHes the basic fields and returns deep detail", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({
        data: {
          id: 12,
          name: "Acme Renamed",
          slug: "acme",
          base_currency: "USD",
          timezone: "UTC",
          is_locked: false,
          locked_at: null,
          locked_by: null,
          created_at: null,
          counters: { staff_members: 1, clients: 0, projects: 0, invoices: 0 },
          owner: null,
          staff_members: [],
          client_memberships: [],
          recent_projects: [],
          recent_invoices: [],
          brand: { brand_color: null, has_logo: false },
          payment: { details_configured: false, qr_configured: false },
        },
      }),
    } as Response);
    const res = await updatePlatformAgency(12, { name: "Acme Renamed", base_currency: "USD", timezone: "UTC" });
    expect(res.name).toBe("Acme Renamed");
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/agencies/12",
      expect.objectContaining({
        method: "PATCH",
        body: JSON.stringify({ name: "Acme Renamed", base_currency: "USD", timezone: "UTC" }),
      })
    );
  });

  it("updatePlatformAgency surfaces validation details on 422", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 422,
      json: async () => ({
        error: {
          code: "VALIDATION_FAILED",
          message: "The given data was invalid.",
          details: { slug: ["The slug cannot be changed."] },
        },
      }),
    } as Response);
    await expect(updatePlatformAgency(12, { name: "X" })).rejects.toMatchObject({
      code: "VALIDATION_FAILED",
      status: 422,
      details: { slug: ["The slug cannot be changed."] },
    });
  });

  it("deletePlatformAgency DELETEs with the slug confirmation body", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: { deleted: true, id: 12 } }),
    } as Response);
    const res = await deletePlatformAgency(12, "acme");
    expect(res).toEqual({ deleted: true, id: 12 });
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/agencies/12",
      expect.objectContaining({ method: "DELETE", body: JSON.stringify({ slug: "acme" }) })
    );
  });

  it("deletePlatformAgency surfaces the lock precondition code on 422", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 422,
      json: async () => ({
        error: { code: "AGENCY_DELETE_REQUIRES_LOCK", message: "Lock first." },
      }),
    } as Response);
    await expect(deletePlatformAgency(12, "acme")).rejects.toMatchObject({
      code: "AGENCY_DELETE_REQUIRES_LOCK",
      status: 422,
    });
  });

  it("listPlatformUsersPage passes search and pagination to the BFF", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({
        data: [
          {
            id: 7,
            name: "Demo Owner",
            email: "owner@demo.test",
            locale: "vi",
            is_active: true,
            last_login_at: null,
            created_at: null,
            memberships_count: 3,
            active_memberships_count: 2,
          },
        ],
        meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
      }),
    } as Response);
    const res = await listPlatformUsersPage({ page: 1, per_page: 15, search: "demo" });
    expect(res.data[0].email).toBe("owner@demo.test");
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/users?page=1&per_page=15&search=demo",
      expect.objectContaining({ headers: expect.objectContaining({ Accept: "application/json" }) })
    );
  });

  it("deactivatePlatformUser POSTs to the deactivate endpoint", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({
        data: {
          id: 7,
          name: "Demo Owner",
          email: "owner@demo.test",
          locale: "vi",
          is_active: false,
          last_login_at: null,
          created_at: null,
          memberships_count: 1,
          active_memberships_count: 1,
          memberships: [],
        },
      }),
    } as Response);
    const res = await deactivatePlatformUser(7);
    expect(res.is_active).toBe(false);
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/users/7/deactivate",
      expect.objectContaining({ method: "POST" })
    );
  });

  it("createPlatformAccount POSTs the account payload", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 201,
      json: async () => ({
        data: {
          id: 3,
          name: "CS One",
          email: "cs@system.com",
          role: "customer_service",
          is_active: true,
          is_current: false,
          created_at: null,
          updated_at: null,
        },
      }),
    } as Response);
    const payload = {
      name: "CS One",
      email: "cs@system.com",
      password: "secret-pass",
      role: "customer_service" as const,
    };
    const res = await createPlatformAccount(payload);
    expect(res.role).toBe("customer_service");
    expect(fetch).toHaveBeenCalledWith(
      "/api/platform/accounts",
      expect.objectContaining({ method: "POST", body: JSON.stringify(payload) })
    );
  });

  it("deactivatePlatformAccount surfaces the last-super-admin code on 422", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 422,
      json: async () => ({
        error: { code: "PLATFORM_LAST_SUPER_ADMIN", message: "Last super admin." },
      }),
    } as Response);
    await expect(deactivatePlatformAccount(1)).rejects.toMatchObject({
      code: "PLATFORM_LAST_SUPER_ADMIN",
      status: 422,
    });
  });

  it("listPlatformAccountsPage surfaces FORBIDDEN for non-super-admin roles", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 403,
      json: async () => ({ error: { code: "FORBIDDEN", message: "Forbidden." } }),
    } as Response);
    await expect(listPlatformAccountsPage()).rejects.toMatchObject({
      code: "FORBIDDEN",
      status: 403,
    });
  });
});
