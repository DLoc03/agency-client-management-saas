/**
 * Login page — /[locale]/login  (FE-002; UI refresh FE-017; split layout FE-036 batch 3)
 * Public route. Redirects to /dashboard if already authenticated.
 * Layout per DEC-038 / UI_GUIDELINES §17 (PO-approved Mẫu B, 2026-12-07):
 * full-screen split — a light-violet brand column (logo, headline, three
 * feature points, one clearly-labelled preview stat card) on the left and
 * the sign-in form on a white column on the right. The page backdrop is a
 * separate decorative layer so motion can be attached to it later without
 * touching the layout; its drift is very slow and fully disabled under
 * prefers-reduced-motion. The decorative layer is hidden below lg: on
 * mobile its large blurred, animated blobs bled past their clip and
 * painted over the brand strip / form area (mobile overlay defect,
 * FE-036 batch 4) — on small screens the brand column collapses to a
 * static strip stacked above the form instead. The form itself
 * (LoginForm) is unchanged.
 */

import { getLocale, getTranslations } from "next-intl/server";
import { Link } from "@/i18n/routing";
import { LoginForm } from "@/components/auth/LoginForm";
import { Logo } from "@/components/shell/Logo";
import { Icon } from "@/components/shell/Icon";

const BRAND_FEATURES = [
  { icon: "folder-kanban", titleKey: "projectsTitle", bodyKey: "projectsBody" },
  { icon: "receipt", titleKey: "billingTitle", bodyKey: "billingBody" },
  { icon: "chart-bar", titleKey: "insightsTitle", bodyKey: "insightsBody" },
] as const;

const PREVIEW_STATS = [
  { value: "24", labelKey: "projectsLabel" },
  { value: "86%", labelKey: "paidLabel" },
  { value: "132", labelKey: "tasksLabel" },
] as const;

export default async function LoginPage({
  searchParams,
}: {
  searchParams: Promise<{ returnTo?: string; notice?: string }>;
}) {
  const { returnTo, notice } = await searchParams;
  const t = await getTranslations("Auth.login");
  const brand = await getTranslations("Auth.login.brand");
  const home = await getTranslations("Home");
  const shell = await getTranslations("Shell");
  const locale = await getLocale();

  return (
    <div className="relative flex min-h-screen flex-col overflow-x-clip bg-background text-foreground">
      <style>{`
        @keyframes login-decor-drift {
          from { transform: translate3d(0, 0, 0) scale(1); }
          to { transform: translate3d(2.5rem, -1.5rem, 0) scale(1.08); }
        }
        .login-decor-blob {
          animation: login-decor-drift 36s ease-in-out infinite alternate;
        }
        @media (prefers-reduced-motion: reduce) {
          .login-decor-blob { animation: none; }
        }
      `}</style>

      {/* Decorative background layer — purely visual, kept separate from
          the content so animation can be attached here later (§17).
          Hidden below lg: the blurred animated blobs escaped their
          overflow clip on mobile browsers and overlaid the content. */}
      <div aria-hidden="true" className="pointer-events-none absolute inset-0 hidden overflow-hidden lg:block">
        <div className="login-decor-blob absolute -left-40 top-1/4 h-[480px] w-[480px] rounded-full bg-primary/10 blur-3xl" />
        <div className="login-decor-blob absolute -right-32 -top-24 h-[420px] w-[420px] rounded-full bg-violet-300/20 blur-3xl [animation-delay:-18s]" />
      </div>

      {/* Header */}
      <header className="relative z-10 flex items-center justify-between px-6 py-4 md:px-10">
        <Link
          href="/"
          className="text-sm text-muted-foreground transition-colors hover:text-foreground"
        >
          ← {t("backHome")}
        </Link>
        <span className="flex items-center gap-2 text-sm text-muted-foreground">
          <Link href="/login" locale="en" className={locale === "en" ? "font-semibold text-foreground" : "hover:text-foreground"}>
            English
          </Link>
          <span aria-hidden="true">·</span>
          <Link href="/login" locale="vi" className={locale === "vi" ? "font-semibold text-foreground" : "hover:text-foreground"}>
            Tiếng Việt
          </Link>
        </span>
      </header>

      {/* Split: brand column + form column */}
      <main className="relative z-10 grid flex-1 lg:grid-cols-[46%_54%]">
        {/* Brand column (desktop) */}
        <section className="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-violet-100 via-[#F1EDFF] to-slate-50 px-10 py-10 lg:flex xl:px-14">
          <div className="flex items-center gap-3">
            <Logo variant="violet" className="h-11 w-11" />
            <span className="text-xl font-extrabold tracking-tight">{shell("brand")}</span>
          </div>

          <div className="max-w-md">
            <h2 className="text-[32px] font-bold leading-tight tracking-tight text-slate-900">
              {brand("headline")}
            </h2>
            <p className="mt-4 text-[15px] leading-relaxed text-slate-600">
              {brand("subline")}
            </p>

            <ul className="mt-10 space-y-5">
              {BRAND_FEATURES.map((f) => (
                <li key={f.titleKey} className="flex items-start gap-4">
                  <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white shadow-soft-sm">
                    <Icon name={f.icon} className="h-5 w-5 text-primary-text" />
                  </span>
                  <span>
                    <span className="block font-semibold text-slate-900">
                      {brand(`features.${f.titleKey}`)}
                    </span>
                    <span className="mt-0.5 block text-sm leading-relaxed text-slate-600">
                      {brand(`features.${f.bodyKey}`)}
                    </span>
                  </span>
                </li>
              ))}
            </ul>
          </div>

          {/* Illustrative preview card — generic product figures, labelled
              as a preview; not real customer data. */}
          <div className="max-w-md rounded-card bg-white p-5 shadow-soft">
            <p className="text-xs font-medium uppercase tracking-wide text-slate-500">
              {brand("previewCaption")}
            </p>
            <div className="mt-3 grid grid-cols-3 gap-4">
              {PREVIEW_STATS.map((s) => (
                <div key={s.labelKey}>
                  <div className="text-xl font-bold tabular-nums text-slate-900">{s.value}</div>
                  <div className="mt-0.5 text-xs leading-snug text-slate-500">
                    {brand(`preview.${s.labelKey}`)}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* Brand strip (mobile / tablet) */}
        <div className="flex items-center gap-3 px-6 pt-2 lg:hidden">
          <Logo variant="violet" className="h-9 w-9 shrink-0" />
          <div className="min-w-0">
            <p className="truncate text-base font-extrabold tracking-tight">{shell("brand")}</p>
            <p className="truncate text-xs text-muted-foreground">{brand("headline")}</p>
          </div>
        </div>

        {/* Form column */}
        <section className="flex flex-col bg-white px-4 py-6 sm:px-8">
          <div className="flex flex-1 items-center justify-center">
            <div className="w-full max-w-[392px] py-6">
              <h1 className="text-2xl font-bold tracking-tight">{t("heading")}</h1>
              <p className="mt-1.5 text-sm text-muted-foreground">{t("subtitle")}</p>

              {notice === "ownership_transferred" && (
                <div role="status" className="mt-5 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">
                  {t("ownershipTransferredNotice")}
                </div>
              )}

              <div className="mt-6">
                <LoginForm redirectTo={returnTo} />
              </div>

              {/* Client Portal cross-link */}
              <p className="mt-8 border-t border-slate-100 pt-5 text-sm text-muted-foreground">
                {t("portalPrompt")}{" "}
                <Link
                  href="/portal/login"
                  className="border-b border-border pb-0.5 font-semibold text-foreground transition-colors hover:border-primary hover:text-primary-text"
                >
                  {t("portalLink")} →
                </Link>
              </p>
            </div>
          </div>

          <footer className="pt-4 text-center text-xs text-muted-foreground">
            © 2026 {shell("brand")} · {home("footerNote")}
          </footer>
        </section>
      </main>
    </div>
  );
}
