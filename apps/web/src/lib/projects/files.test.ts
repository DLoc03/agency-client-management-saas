import { describe, expect, it } from "vitest";
import {
  formatFileSize,
  replaceCurrentVersion,
  versionErrorKey,
  versionLabel,
  type ProjectFileItem,
} from "./files";

const file = (partial: Partial<ProjectFileItem>): ProjectFileItem => ({
  id: 1,
  original_name: "a.pdf",
  mime_type: "application/pdf",
  size_bytes: 10,
  uploader_kind: "staff",
  client_visible: true,
  created_at: "2026-12-14T00:00:00Z",
  ...partial,
});

describe("versionLabel", () => {
  it("labels versions from v1", () => {
    expect(versionLabel(1)).toBe("v1");
    expect(versionLabel(3)).toBe("v3");
    expect(versionLabel(undefined)).toBe("v1");
    expect(versionLabel(0)).toBe("v1");
  });
});

describe("formatFileSize", () => {
  it("formats bytes and megabytes per locale", () => {
    expect(formatFileSize(512, "en")).toBe("512 B");
    expect(formatFileSize(1536, "en")).toBe("1.5 KB");
    expect(formatFileSize(20 * 1024 * 1024, "en")).toBe("20 MB");
    expect(formatFileSize(null, "vi")).toContain("0");
  });
});

describe("replaceCurrentVersion", () => {
  it("swaps the group row for the new version on top", () => {
    const old = file({ id: 5, version_group_id: 5, version_number: 1 });
    const other = file({ id: 9, version_group_id: 9, version_number: 2 });
    const next = file({ id: 12, version_group_id: 5, version_number: 2 });
    expect(replaceCurrentVersion([old, other], next).map((f) => f.id)).toEqual([12, 9]);
  });
});

describe("versionErrorKey", () => {
  it("never exposes raw statuses", () => {
    expect(versionErrorKey(404)).toBe("errors.notAvailable");
    expect(versionErrorKey(403)).toBe("errors.notAvailable");
    expect(versionErrorKey(422)).toBe("errors.invalidFile");
    expect(versionErrorKey(500)).toBe("errors.generic");
    expect(versionErrorKey(undefined)).toBe("errors.generic");
  });
});
