/**
 * LocaleSwitcher — FE-002, FIX-060
 * Portal language toggle: circular flag button (one tap switches to the
 * other language), matching the staff LanguageToggle look. Keeps the
 * FIX-054 write-through to the client account.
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
      className="relative inline-flex h-10 w-10 items-center justify-center rounded-full text-foreground transition-colors hover:bg-accent/50 disabled:opacity-60"
    >
      <span className="inline-flex h-[24px] w-[24px] overflow-hidden rounded-full">
        <FlagIcon locale={locale} className="h-full w-full" />
      </span>
    </button>
  );
}