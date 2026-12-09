/**
 * LocaleSwitcher — FE-002, FIX-060; FE-038: text form.
 * Portal language toggle as plain text "VI / EN" (the flag button is
 * gone with the white-label header): the active locale is semibold
 * slate-900, the other is muted and clickable. Keeps the FIX-054
 * write-through to the client account. Used only by the Portal
 * header — the staff surface has its own LanguageToggle.
 */

"use client";

import { usePathname, useRouter } from "@/i18n/routing";
import { useLocale, useTranslations } from "next-intl";
import { useTransition } from "react";
import { updateProfileLocale, usePortalAuth } from "@/lib/portal-auth";

export function LocaleSwitcher() {
  const locale = useLocale();
  const router = useRouter();
  const pathname = usePathname();
  const t = useTranslations("Common");
  const [isPending, startTransition] = useTransition();
  const { session } = usePortalAuth();

  const switchTo = (next: string) => {
    if (next === locale || isPending) return;
    startTransition(() => {
      router.replace(pathname, { locale: next });
    });
    if (session) {
      void updateProfileLocale(next);
    }
  };

  const optionClass = (active: boolean) =>
    `rounded px-1 py-0.5 text-sm transition-colors ${
      active
        ? "font-semibold text-slate-900"
        : "font-medium text-slate-500 hover:text-slate-900"
    }`;

  return (
    <div
      role="group"
      aria-label={t("switchLanguage")}
      className="flex items-center gap-1"
    >
      <button
        type="button"
        onClick={() => switchTo("vi")}
        disabled={isPending}
        aria-pressed={locale === "vi"}
        className={optionClass(locale === "vi")}
      >
        VI
      </button>
      <span aria-hidden="true" className="text-sm text-slate-300">
        /
      </span>
      <button
        type="button"
        onClick={() => switchTo("en")}
        disabled={isPending}
        aria-pressed={locale === "en"}
        className={optionClass(locale === "en")}
      >
        EN
      </button>
    </div>
  );
}
