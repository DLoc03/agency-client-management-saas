"use client";

import { useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import type { HelpTopic } from "@/lib/help/topics";

type HelpStep = { title: string; body: string };

/**
 * FE-062 (PO 2026-12-15, hybrid guidance): one question-mark button on a
 * feature card; multi-feature cards open a guide list first, then the
 * chosen feature tour (back to list included).
 * No forced first-run tour — the user opens it when needed. Content lives
 * in the Help i18n namespace (EN = VI); each step names the action and
 * what it is for. Portal variant follows the agency brand with the white
 * guard (--brand-tint/--brand-ink), Workspace the violet identity.
 */
export function HelpHint({
  topic,
  topics,
  variant = "app",
}: {
  topic?: HelpTopic;
  topics?: HelpTopic[];
  variant?: "app" | "portal";
}) {
  const t = useTranslations("Help");
  const [open, setOpen] = useState(false);
  const [step, setStep] = useState(0);
  const closeRef = useRef<HTMLButtonElement>(null);
  // PO 2026-12-15: a card holding several features shows ONE question
  // button opening a guide list; picking a guide starts its tour, with a
  // way back to the list. A single-feature card opens its tour directly.
  const multi = (topics?.length ?? 0) > 1;
  const [selected, setSelected] = useState<HelpTopic | null>(null);
  const active = multi ? selected : (topic ?? topics?.[0] ?? null);

  const title = active ? t(`topics.${active}.title`) : t("chooseTitle");
  const steps = active
    ? (t.raw(`topics.${active}.steps`) as HelpStep[])
    : [];
  const last = steps.length - 1;

  useEffect(() => {
    if (!open) return;
    setStep(0);
    setSelected(null);
    closeRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        event.preventDefault();
        setOpen(false);
      }
    };
    document.addEventListener("keydown", onKeyDown);
    return () => document.removeEventListener("keydown", onKeyDown);
  }, [open]);

  const portal = variant === "portal";
  const accentButton = portal
    ? "text-white"
    : "bg-primary text-primary-foreground hover:bg-primary/90";
  const accentStyle = portal
    ? { backgroundColor: "var(--brand)", color: "var(--brand-on)" }
    : undefined;

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        title={multi ? t("openListLabel") : t("openLabel", { topic: title })}
        aria-label={multi ? t("openListLabel") : t("openLabel", { topic: title })}
        className={`inline-flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-full transition-colors motion-reduce:transition-none ${
          portal ? "" : "bg-primary/10 text-primary hover:bg-primary/20"
        }`}
        style={
          portal
            ? { backgroundColor: "var(--brand-tint)", color: "var(--brand-ink)" }
            : undefined
        }
      >
        <Icon name="help-circle" className="h-4 w-4" />
      </button>
      {open && typeof document !== "undefined"
        ? createPortal(
            <div className="fixed inset-0 z-[70] flex items-center justify-center p-4">
              <div
                aria-hidden="true"
                className="absolute inset-0 bg-black/50"
                onClick={() => setOpen(false)}
              />
              <div
                role="dialog"
                aria-modal="true"
                aria-label={title}
                className="scrollbar-thin relative max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto rounded-card bg-card p-6 text-card-foreground shadow-soft-lg"
              >
                <div className="flex items-start justify-between gap-3">
                  <h2 className="text-lg font-semibold">{title}</h2>
                  <button
                    ref={closeRef}
                    type="button"
                    onClick={() => setOpen(false)}
                    aria-label={t("close")}
                    className="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-secondary transition-colors hover:bg-slate-200/70 motion-reduce:transition-none"
                  >
                    <Icon name="x" className="h-4 w-4" />
                  </button>
                </div>
                {!active ? (
                  <>
                    <p className="mt-1 text-sm text-muted-foreground">
                      {t("chooseDescription")}
                    </p>
                    <div className="mt-4 flex flex-col gap-2">
                      {(topics ?? []).map((item) => (
                        <button
                          key={item}
                          type="button"
                          onClick={() => {
                            setSelected(item);
                            setStep(0);
                          }}
                          className="flex cursor-pointer items-center gap-3 rounded-xl bg-secondary/60 px-4 py-3 text-left transition-colors hover:bg-secondary motion-reduce:transition-none"
                        >
                          <span className="min-w-0 flex-1">
                            <span className="block text-sm font-semibold">
                              {t(`topics.${item}.title`)}
                            </span>
                            <span className="mt-0.5 block text-xs leading-relaxed text-muted-foreground">
                              {t(`topics.${item}.summary`)}
                            </span>
                          </span>
                          <Icon
                            name="arrow-right"
                            className="h-4 w-4 shrink-0 text-muted-foreground"
                          />
                        </button>
                      ))}
                    </div>
                  </>
                ) : (
                  <>
                {multi ? (
                  <button
                    type="button"
                    onClick={() => {
                      setSelected(null);
                      setStep(0);
                    }}
                    className="mt-2 inline-flex cursor-pointer items-center gap-1 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground motion-reduce:transition-none"
                  >
                    <Icon name="chevron-left" className="h-3.5 w-3.5" />
                    {t("backToList")}
                  </button>
                ) : null}
                <p className="mt-1 text-xs font-medium text-muted-foreground">
                  {t("stepOf", { current: step + 1, total: steps.length })}
                </p>
                <div className="mt-3 flex gap-1.5" aria-hidden="true">
                  {steps.map((_, index) => (
                    <span
                      key={index}
                      className={`h-1.5 flex-1 rounded-full ${
                        index <= step ? "" : "bg-slate-200"
                      }`}
                      style={
                        index <= step
                          ? {
                              backgroundColor: portal
                                ? "var(--brand-ink)"
                                : "var(--color-primary, #7B61FF)",
                            }
                          : undefined
                      }
                    />
                  ))}
                </div>
                <h3 className="mt-5 text-base font-semibold">
                  {steps[step].title}
                </h3>
                <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                  {steps[step].body}
                </p>
                <div className="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-between">
                  <button
                    type="button"
                    disabled={step === 0}
                    onClick={() => setStep((value) => Math.max(0, value - 1))}
                    className="cursor-pointer rounded-lg bg-secondary px-4 py-2 text-sm font-medium transition-colors hover:bg-slate-200/70 disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none"
                  >
                    {t("back")}
                  </button>
                  {step < last ? (
                    <button
                      type="button"
                      onClick={() =>
                        setStep((value) => Math.min(last, value + 1))
                      }
                      className={`cursor-pointer rounded-lg px-4 py-2 text-sm font-medium transition-colors motion-reduce:transition-none ${accentButton}`}
                      style={accentStyle}
                    >
                      {t("next")}
                    </button>
                  ) : (
                    <button
                      type="button"
                      onClick={() => setOpen(false)}
                      className={`cursor-pointer rounded-lg px-4 py-2 text-sm font-medium transition-colors motion-reduce:transition-none ${accentButton}`}
                      style={accentStyle}
                    >
                      {t("close")}
                    </button>
                  )}
                </div>
                  </>
                )}
              </div>
            </div>,
            document.body,
          )
        : null}
    </>
  );
}
