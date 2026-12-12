import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  createTimeEntry,
  deleteTimeEntry,
  effectiveCapacityStatus,
  formatMinutes,
  getWeeklyCapacity,
  listMemberRates,
  listTimeEntriesPage,
  shiftWeek,
  updateMemberRate,
  updateTimeEntry,
} from "./api";

describe("Time entries API (FE-047)", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("lists entries with filters and totals through the BFF", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({
        data: [{ id: 1, duration_minutes: 90 }],
        totals: { total_minutes: 90, billable_minutes: 90, non_billable_minutes: 0 },
        meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
      }),
    } as Response);

    const page = await listTimeEntriesPage({ project_id: 5, billable: true, page: 1, task_id: undefined });
    expect(page.totals?.total_minutes).toBe(90);
    expect(fetch).toHaveBeenCalledWith(
      "/api/time-entries?project_id=5&billable=true&page=1",
      expect.objectContaining({ headers: expect.objectContaining({ Accept: "application/json" }) })
    );
  });

  it("creates a manual entry", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 201,
      json: async () => ({ data: { id: 2, duration_minutes: 60 } }),
    } as Response);

    const entry = await createTimeEntry({
      project_id: 5,
      task_id: null,
      started_at: "2026-12-12T09:00:00.000Z",
      ended_at: "2026-12-12T10:00:00.000Z",
      billable: true,
      note: null,
    });
    expect(entry.id).toBe(2);
    expect(fetch).toHaveBeenCalledWith(
      "/api/time-entries",
      expect.objectContaining({ method: "POST" })
    );
  });

  it("updates and deletes an entry", async () => {
    vi.mocked(fetch)
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        json: async () => ({ data: { id: 2, billable: false } }),
      } as Response)
      .mockResolvedValueOnce({ ok: true, status: 204, json: async () => null } as Response);

    await expect(updateTimeEntry(2, { billable: false })).resolves.toMatchObject({ billable: false });
    await deleteTimeEntry(2);
    expect(fetch).toHaveBeenLastCalledWith(
      "/api/time-entries/2",
      expect.objectContaining({ method: "DELETE" })
    );
  });

  it("surfaces the billed-lock error code and field", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 422,
      json: async () => ({
        error: { code: "TIME_ENTRY_BILLED_LOCKED", message: "Locked", details: { field: "id" } },
      }),
    } as Response);

    await expect(updateTimeEntry(2, { billable: false })).rejects.toMatchObject({
      code: "TIME_ENTRY_BILLED_LOCKED",
      status: 422,
      field: "id",
    });
  });

  it("formats exact minutes", () => {
    expect(formatMinutes(0)).toBe("0m");
    expect(formatMinutes(45)).toBe("45m");
    expect(formatMinutes(120)).toBe("2h");
    expect(formatMinutes(150)).toBe("2h 30m");
  });
});

describe("Member rates + weekly capacity API (FE-048)", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("lists member rates with currency through the BFF", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({
        data: [{ membership_id: 3, name: "Demo PM", cost_rate: 250000, billable_rate: null }],
        currency: "VND",
      }),
    } as Response);

    const res = await listMemberRates();
    expect(res.currency).toBe("VND");
    expect(res.data[0].cost_rate).toBe(250000);
    expect(fetch).toHaveBeenCalledWith(
      "/api/time/rates",
      expect.objectContaining({ headers: expect.objectContaining({ Accept: "application/json" }) })
    );
  });

  it("updates a member rate, clearing with null", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: true,
      status: 200,
      json: async () => ({ data: { membership_id: 3, cost_rate: null, weekly_capacity_minutes: 2400 } }),
    } as Response);

    const updated = await updateMemberRate(3, { cost_rate: null, weekly_capacity_minutes: 2400 });
    expect(updated.cost_rate).toBeNull();
    expect(fetch).toHaveBeenCalledWith(
      "/api/time/rates/3",
      expect.objectContaining({
        method: "PATCH",
        body: JSON.stringify({ cost_rate: null, weekly_capacity_minutes: 2400 }),
      })
    );
  });

  it("surfaces 403 for non-Owner rate access", async () => {
    vi.mocked(fetch).mockResolvedValueOnce({
      ok: false,
      status: 403,
      json: async () => ({ error: { code: "FORBIDDEN", message: "Forbidden" } }),
    } as Response);

    await expect(listMemberRates()).rejects.toMatchObject({ code: "FORBIDDEN", status: 403 });
  });

  it("loads weekly capacity with and without a week anchor", async () => {
    vi.mocked(fetch)
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        json: async () => ({
          data: [{ membership_id: 3, status: "overloaded", utilization_percent: 120 }],
          week: { start: "2026-12-07", end: "2026-12-13", timezone: "Asia/Ho_Chi_Minh" },
        }),
      } as Response)
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        json: async () => ({ data: [], week: { start: "2026-12-14", end: "2026-12-20", timezone: "UTC" } }),
      } as Response);

    const current = await getWeeklyCapacity();
    expect(current.data[0].status).toBe("overloaded");
    expect(fetch).toHaveBeenNthCalledWith(1, "/api/time/capacity", expect.anything());

    await getWeeklyCapacity("2026-12-16");
    expect(fetch).toHaveBeenNthCalledWith(2, "/api/time/capacity?week=2026-12-16", expect.anything());
  });

  it("shows overloaded whenever committed exceeds capacity (41h vs 40h week)", () => {
    const row = (committed: number, capacity: number, status: "available" | "busy" | "overloaded") =>
      effectiveCapacityStatus({
        committed_minutes: committed,
        weekly_capacity_minutes: capacity,
        status,
      });
    // RC-2 acceptance: 41h committed on a 40h week must not read busy.
    expect(row(2460, 2400, "busy")).toBe("overloaded");
    expect(row(2401, 2400, "busy")).toBe("overloaded");
    expect(row(60, 0, "busy")).toBe("overloaded");
    // At or under capacity the API status stands (busy from 80%).
    expect(row(2400, 2400, "busy")).toBe("busy");
    expect(row(1920, 2400, "busy")).toBe("busy");
    expect(row(1919, 2400, "available")).toBe("available");
    expect(row(0, 2400, "available")).toBe("available");
  });

  it("shifts week anchors by whole weeks across month ends", () => {
    expect(shiftWeek("2026-12-07", 1)).toBe("2026-12-14");
    expect(shiftWeek("2026-12-07", -1)).toBe("2026-11-30");
    expect(shiftWeek("2026-12-28", 1)).toBe("2027-01-04");
  });
});
