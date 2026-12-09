"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";

/**
 * FIX-058 — the system-wide saved confirmation (PO rule: NO global toast).
 *
 * Extracted from the original install on the Portal account page
 * (FE-033): after a successful save, a check + "Saved" line appears
 * directly under the Save button, starts fading at 2.5s (500ms opacity
 * transition) and is removed at 3s. Errors keep surfacing at the point
 * of interaction as before (DEC-025); this hook only handles success.
 *
 * Usage:
 *   const saved = useSavedConfirmation();
 *   ... on success: saved.flashSaved();
 *   <SavedConfirmation saved={saved.saved} fading={saved.fading} />
 */
export function useSavedConfirmation() {
  const [saved, setSaved] = useState(false);
  const [fading, setFading] = useState(false);
  const timers = useRef<{
    fade?: ReturnType<typeof setTimeout>;
    hide?: ReturnType<typeof setTimeout>;
  }>({});

  const clearTimers = useCallback(() => {
    clearTimeout(timers.current.fade);
    clearTimeout(timers.current.hide);
  }, []);

  const flashSaved = useCallback(() => {
    clearTimers();
    setSaved(true);
    setFading(false);
    timers.current.fade = setTimeout(() => setFading(true), 2500);
    timers.current.hide = setTimeout(() => {
      setSaved(false);
      setFading(false);
    }, 3000);
  }, [clearTimers]);

  useEffect(() => clearTimers, [clearTimers]);

  return { saved, fading, flashSaved };
}

export function SavedConfirmation({
  saved,
  fading,
  className,
}: {
  saved: boolean;
  fading: boolean;
  className?: string;
}) {
  const t = useTranslations("Common");
  if (!saved) return null;
  return (
    <p
      role="status"
      aria-live="polite"
      className={`flex items-center gap-1.5 text-sm font-medium text-green-700 transition-opacity duration-500 ${
        fading ? "opacity-0" : "opacity-100"
      }${className ? ` ${className}` : ""}`}
    >
      <Icon name="check" className="h-4 w-4" />
      {t("saved")}
    </p>
  );
}
