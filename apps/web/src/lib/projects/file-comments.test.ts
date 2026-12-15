import { describe, expect, it } from "vitest";
import {
  canDeleteFileComment,
  canEditFileComment,
  fileCommentErrorKey,
  isEditedFileComment,
} from "./file-comments";

const mine = { author: { id: 7, name: "Me" } };
const theirs = { author: { id: 9, name: "Other" } };

describe("file comment permissions (AP-3)", () => {
  it("only the author edits", () => {
    expect(canEditFileComment(mine, 7)).toBe(true);
    expect(canEditFileComment(theirs, 7)).toBe(false);
    expect(canEditFileComment(mine, null)).toBe(false);
  });

  it("author or staff moderator deletes; clients own only", () => {
    expect(canDeleteFileComment(mine, 7, false)).toBe(true);
    expect(canDeleteFileComment(theirs, 7, false)).toBe(false);
    expect(canDeleteFileComment(theirs, 7, true)).toBe(true);
  });

  it("edited marker needs a real gap", () => {
    expect(
      isEditedFileComment({ created_at: "2026-12-15T10:00:00Z", updated_at: "2026-12-15T10:00:00Z" }),
    ).toBe(false);
    expect(
      isEditedFileComment({ created_at: "2026-12-15T10:00:00Z", updated_at: "2026-12-15T10:05:00Z" }),
    ).toBe(true);
    expect(isEditedFileComment({ created_at: "2026-12-15T10:00:00Z" })).toBe(false);
  });

  it("error keys stay localized buckets", () => {
    expect(fileCommentErrorKey(404)).toBe("errors.notAvailable");
    expect(fileCommentErrorKey(403)).toBe("errors.notAvailable");
    expect(fileCommentErrorKey(422)).toBe("errors.invalid");
    expect(fileCommentErrorKey(500)).toBe("errors.generic");
    expect(fileCommentErrorKey(null)).toBe("errors.generic");
  });
});
