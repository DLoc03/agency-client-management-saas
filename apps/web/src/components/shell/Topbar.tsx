"use client";

import { useTranslations } from "next-intl";
import { Icon } from "./Icon";
import { NotificationBell } from "./NotificationBell";
import { LanguageToggle } from "./LanguageToggle";

type TopbarProps = {
  onMenuClick: () => void;
};

export function Topbar({ onMenuClick }: TopbarProps) {
  const t = useTranslations("Shell");

  return (
    <header className="sticky top-0 z-30 flex h-16 items-center gap-3 bg-white/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-white/85">
      {/* Faint vertical divider where the topbar meets the sidebar
          (DEC-038 §17); desktop only — mobile has no sidebar edge here. */}
      <span
        aria-hidden="true"
        className="absolute left-0 top-1/2 hidden h-8 w-px -translate-y-1/2 bg-slate-300/50 md:block"
      />
      <button
        type="button"
        className="inline-flex h-9 w-9 items-center justify-center rounded-md border border-border text-foreground transition-colors hover:bg-accent md:hidden"
        onClick={onMenuClick}
        aria-label={t("openMenu")}
      >
        <Icon name="menu" className="h-5 w-5" />
      </button>

      <div className="min-w-0 flex-1">
        <h1 className="truncate text-base font-semibold text-foreground">
          {t("topbarTitle")}
        </h1>
        <p className="truncate text-xs text-muted-foreground">
          {t("topbarSubtitle")}
        </p>
      </div>

      <div className="flex items-center gap-2">
        <LanguageToggle />
        <NotificationBell />
        <span className="hidden rounded-full bg-secondary px-3 py-1 text-xs font-medium text-secondary-foreground sm:inline-flex">
          {t("environment")}
        </span>
      </div>
    </header>
  );
}