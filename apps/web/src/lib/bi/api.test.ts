import { describe, expect, it } from "vitest";
import {
  biExportUrl,
  formatDeltaPercent,
  formatMinutes,
  formatPercent,
  productivityExportUrl,
  approvalExportUrl,
  formatResponseHours,
} from "./api";

describe("bi helpers", () => {
  it("delta percent keeps sign and never fakes a null base as 0%", () => {
    expect(formatDeltaPercent(12.34, "en")).toBe("+12.3%");
    expect(formatDeltaPercent(-5, "en")).toBe("−5%");
    expect(formatDeltaPercent(0, "en")).toBe("0%");
    expect(formatDeltaPercent(null, "en")).toBeNull();
  });

  it("percent renders null margin as null", () => {
    expect(formatPercent(94.92, "en")).toBe("94.9%");
    expect(formatPercent(null, "en")).toBeNull();
  });

  it("minutes read as hours and minutes", () => {
    expect(formatMinutes(0)).toBe("0m");
    expect(formatMinutes(45)).toBe("45m");
    expect(formatMinutes(710)).toBe("11h 50m");
    expect(formatMinutes(120)).toBe("2h");
  });

  it("export urls carry period, sort and locale; aging only locale", () => {
    expect(
      biExportUrl("projects", {
        from: "2026-07-01",
        to: "2026-12-16",
        sort: "margin_percent",
        locale: "vi",
      }),
    ).toBe(
      "/api/bi/profitability/projects/export?from=2026-07-01&to=2026-12-16&sort=margin_percent&locale=vi",
    );
    expect(biExportUrl("aging", { from: "2026-07-01", locale: "en" })).toBe(
      "/api/bi/receivables/aging/export?locale=en",
    );
  });

  it("productivity export urls carry filters, granularity and locale", () => {
    expect(
      productivityExportUrl("people", {
        from: "2026-10-01",
        to: "2026-12-16",
        team_id: 7,
        locale: "vi",
      }),
    ).toBe(
      "/api/bi/productivity/people/export?from=2026-10-01&to=2026-12-16&team_id=7&locale=vi",
    );
    expect(
      productivityExportUrl("trend", { granularity: "month", locale: "en" }),
    ).toBe("/api/bi/productivity/trend/export?granularity=month&locale=en");
  });
  it("approval export urls carry filters and locale", () => {
    expect(
      approvalExportUrl("clients", {
        from: "2026-10-01",
        to: "2026-12-17",
        client_id: 3,
        locale: "vi",
      }),
    ).toBe(
      "/api/bi/approvals/clients/export?from=2026-10-01&to=2026-12-17&client_id=3&locale=vi",
    );
    expect(approvalExportUrl("locked-files", { locale: "en" })).toBe(
      "/api/bi/approvals/locked-files/export?locale=en",
    );
  });

  it("response hours read as friendly day/hour, null stays null", () => {
    const vi = { day: " ngày", hour: " giờ", minute: " phút" };
    expect(formatResponseHours(26, vi)).toBe("1 ngày 2 giờ");
    expect(formatResponseHours(48, vi)).toBe("2 ngày");
    expect(formatResponseHours(5.5, vi)).toBe("5 giờ 30 phút");
    expect(formatResponseHours(0.75, vi)).toBe("45 phút");
    expect(formatResponseHours(null, vi)).toBeNull();
  });
});
