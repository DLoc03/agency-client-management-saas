import { describe, expect, it } from "vitest";
import { filterOptions, normalizeForSearch, SEARCHABLE_THRESHOLD } from "./select";

const tz = (v: string) => ({ value: v, label: v });

describe("normalizeForSearch", () => {
  it("lowercases", () => {
    expect(normalizeForSearch("Asia/Ho_Chi_Minh")).toBe("asia ho chi minh");
    expect(normalizeForSearch("VND — Vietnamese Dong")).toBe("vnd — vietnamese dong");
  });

  it("strips Vietnamese diacritics, including đ/Đ", () => {
    expect(normalizeForSearch("Đồng")).toBe("dong");
    expect(normalizeForSearch("Việt Nam")).toBe("viet nam");
    expect(normalizeForSearch("Hà Nội")).toBe("ha noi");
    expect(normalizeForSearch("Hạ Long")).toBe("ha long");
    expect(normalizeForSearch("TP.HCM")).toBe("tp hcm");
  });

  it("unifies separators (space, _, -, ., /, ,)", () => {
    expect(normalizeForSearch("ho_chi-minh")).toBe("ho chi minh");
    expect(normalizeForSearch("ho   chi\tminh")).toBe("ho chi minh");
    expect(normalizeForSearch("Asia/Ho_Chi_Minh")).toBe("asia ho chi minh");
  });
});

describe("filterOptions", () => {
  const options = [
    tz("Asia/Ho_Chi_Minh"),
    tz("Asia/Saigon"),
    tz("Asia/Tokyo"),
    tz("Europe/London"),
    { value: "VND", label: "VND — Vietnamese Dong" },
    { value: "USD", label: "USD — US Dollar" },
  ];

  it("empty query returns everything", () => {
    expect(filterOptions(options, "")).toEqual(options);
    expect(filterOptions(options, "   ")).toEqual(options);
  });

  it('"ho chi" matches Asia/Ho_Chi_Minh (diacritic/space insensitive)', () => {
    expect(filterOptions(options, "ho chi").map((o) => o.value)).toEqual(["Asia/Ho_Chi_Minh"]);
    expect(filterOptions(options, "HO CHI").map((o) => o.value)).toEqual(["Asia/Ho_Chi_Minh"]);
    expect(filterOptions(options, "ho_chi").map((o) => o.value)).toEqual(["Asia/Ho_Chi_Minh"]);
  });

  it('"tokyo" matches Asia/Tokyo case-insensitively', () => {
    expect(filterOptions(options, "tokyo").map((o) => o.value)).toEqual(["Asia/Tokyo"]);
    expect(filterOptions(options, "TOKYO").map((o) => o.value)).toEqual(["Asia/Tokyo"]);
  });

  it('"dong" matches "VND — Vietnamese Dong"', () => {
    expect(filterOptions(options, "dong").map((o) => o.value)).toEqual(["VND"]);
    expect(filterOptions(options, "vnd").map((o) => o.value)).toEqual(["VND"]);
    expect(filterOptions(options, "vietnamese dong").map((o) => o.value)).toEqual(["VND"]);
  });

  it("Vietnamese-diacritic query matches undiacritic label", () => {
    const localized = [{ value: "VND", label: "VND — Tiền Việt Nam" }, { value: "x", label: "Khác" }];
    expect(filterOptions(localized, "tien viet").map((o) => o.value)).toEqual(["VND"]);
    expect(filterOptions(localized, "tiền").map((o) => o.value)).toEqual(["VND"]);
    expect(filterOptions(localized, "khac").map((o) => o.value)).toEqual(["x"]);
  });

  it("no match returns empty list", () => {
    expect(filterOptions(options, "zzz-no-such")).toEqual([]);
  });

  it("exposes a searchable threshold of 10", () => {
    expect(SEARCHABLE_THRESHOLD).toBe(10);
  });
});
