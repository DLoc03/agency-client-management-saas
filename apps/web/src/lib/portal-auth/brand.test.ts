import { describe, expect, it } from "vitest";
import { brandHover, brandTint, brandVars, parseBrandColor } from "./brand";

describe("parseBrandColor", () => {
  it("accepts a #RRGGBB hex and normalizes case", () => {
    expect(parseBrandColor("#1D4ED8")).toBe("#1d4ed8");
    expect(parseBrandColor("#0e7c66")).toBe("#0e7c66");
  });

  it("rejects anything else", () => {
    expect(parseBrandColor(null)).toBeNull();
    expect(parseBrandColor(undefined)).toBeNull();
    expect(parseBrandColor("")).toBeNull();
    expect(parseBrandColor("red")).toBeNull();
    expect(parseBrandColor("1D4ED8")).toBeNull();
    expect(parseBrandColor("#12345")).toBeNull();
    expect(parseBrandColor("#1234567")).toBeNull();
  });
});

describe("brandHover", () => {
  it("darkens each channel by the 0.78 factor", () => {
    // 0x1d=29→23 (0x17), 0x4e=78→61 (0x3d), 0xd8=216→168 (0xa8)
    expect(brandHover("#1d4ed8")).toBe("#173da8");
    // White scales to 199 per channel.
    expect(brandHover("#ffffff")).toBe("#c7c7c7");
    expect(brandHover("#000000")).toBe("#000000");
  });
});

describe("brandTint", () => {
  it("emits the colour at 10% alpha", () => {
    expect(brandTint("#0e7c66")).toBe("rgb(14 124 102 / 0.1)");
    expect(brandTint("#1d4ed8")).toBe("rgb(29 78 216 / 0.1)");
  });
});

describe("brandVars", () => {
  it("returns all three variables for a valid colour", () => {
    expect(brandVars("#1D4ED8")).toEqual({
      "--brand": "#1d4ed8",
      "--brand-hover": "#173da8",
      "--brand-tint": "rgb(29 78 216 / 0.1)",
    });
  });

  it("returns null when the agency has no brand colour", () => {
    expect(brandVars(null)).toBeNull();
    expect(brandVars("not-a-color")).toBeNull();
  });
});
