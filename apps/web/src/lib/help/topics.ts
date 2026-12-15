/**
 * FE-062 help-hint topics. Each key must exist under Help.topics in both
 * message files with a title and 3–5 steps (guarded by topics.test.ts
 * against the real message JSON).
 */
export const HELP_TOPICS = [
  "downloadLock",
  "fileVersions",
  "approvalDeadline",
  "fileComments",
  "backfillRates",
  "capacity",
  "collaborators",
  "acceptanceRecord",
] as const;

export type HelpTopic = (typeof HELP_TOPICS)[number];
