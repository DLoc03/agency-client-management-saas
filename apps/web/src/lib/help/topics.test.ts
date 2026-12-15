import { describe, expect, it } from "vitest";
import en from "../../../messages/en.json";
import vi from "../../../messages/vi.json";
import { HELP_TOPICS } from "./topics";

type HelpMessages = {
  Help: {
    topics: Record<
      string,
      { title: string; summary: string; steps: Array<{ title: string; body: string }> }
    >;
  };
};

describe("help topics", () => {
  it("every topic has a title and 3-5 steps in both locales", () => {
    for (const messages of [en, vi] as unknown as HelpMessages[]) {
      for (const topic of HELP_TOPICS) {
        const entry = messages.Help.topics[topic];
        expect(entry, topic).toBeDefined();
        expect(entry.title.length).toBeGreaterThan(0);
        expect(entry.summary.length).toBeGreaterThan(0);
        expect(entry.steps.length).toBeGreaterThanOrEqual(3);
        expect(entry.steps.length).toBeLessThanOrEqual(5);
        for (const step of entry.steps) {
          expect(step.title.length).toBeGreaterThan(0);
          expect(step.body.length).toBeGreaterThan(0);
        }
      }
    }
  });

  it("step counts match between locales", () => {
    const enHelp = (en as unknown as HelpMessages).Help.topics;
    const viHelp = (vi as unknown as HelpMessages).Help.topics;
    for (const topic of HELP_TOPICS) {
      expect(viHelp[topic].steps.length).toBe(enHelp[topic].steps.length);
    }
  });
});
