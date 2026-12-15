/**
 * LocaleSwitcher — FE-002, FIX-060; FE-052: Workspace style.
 * The Portal header language control now matches the Workspace
 * topbar (PO 2026-12-14): a round flag button that toggles VI/EN,
 * instead of the plain "VI / EN" text pair. Mechanics unchanged —
 * router.replace plus the FIX-054 write-through to the client
 * account. The staff surface keeps its own LanguageToggle (staff
 * auth); this one writes through the Portal profile.
 */

"use client";

import { usePathname, useRouter } from "@/i18n/routing";
import { useLocale, useTranslations } from "next-intl";
import { useTransition } from "react";
import { FlagIcon } from "@/components/ui/FlagIcon";
import { updateProfileLocale, usePortalAuth } from "@/lib/portal-auth";

export function LocaleSwitcher() {
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();
  const t = useTranslations("Common");
  const [isPending, startTransition] = useTransition();
  const { session } = usePortalAuth();

  const handleSwitch = () => {
    const next = locale === "vi" ? "en" : "vi";
    startTransition(() => {
      router.replace(pathname, { locale: next });
    });
    if (session) {
      void updateProfileLocale(next);
    }
  };

  return (
    <button
      type="button"
      onClick={handleSwitch}
      disabled={isPending}
      aria-label={t("switchLanguage")}
      title={t("switchLanguage")}
      className="relative inline-flex h-10 w-10 items-center justify-center rounded-full text-slate-900 transition-colors hover:bg-slate-100 disabled:opacity-60"
    >
      <span className="inline-flex h-10 w-10 overflow-hidden rounded-full ring-2 ring-slate-200">
        <FlagIcon locale={locale} className="h-full w-full" />
      </span>
    </button>
  );
}
