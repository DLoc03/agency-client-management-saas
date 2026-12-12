import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  createTimeEntry,
  deleteTimeEntry,
  formatMinutes,
  listTimeEntriesPage,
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
