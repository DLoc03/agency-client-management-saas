import type { Metadata } from "next";
import type { ReactNode } from "react";
import { Link } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { SuperAdminAuthProvider } from "@/lib/super-admin";
import { ConfirmDialogProvider } from "@/components/ui/ConfirmDialog";
import { Logo } from "@/components/shell/Logo";
import { SuperAdminSignOutButton } from "@/components/super-admin/SuperAdminSignOutButton";

// FIX-067: Super Admin surface favicon — dark red #991B1B, overriding
// the root layout's staff violet.
export const metadata: Metadata = {
  icons: { icon: "/favicon-red.svg" },
};

export default function SuperAdminLayout({ children }: { children: ReactNode }) {
  const t = useTranslations("SuperAdmin.account");

  return (
    <SuperAdminAuthProvider>
      <ConfirmDialogProvider>
        <div className="flex min-h-screen flex-col bg-slate-50 text-slate-900">
          <header className="border-b border-slate-200 bg-white">
            <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-6 py-4">
              <div className="flex items-center gap-3">
                <Logo variant="violet" className="h-8 w-8" />
                <span className="text-lg font-bold tracking-tight text-slate-800">
                  System Admin
                </span>
              </div>
              <div className="flex items-center gap-5">
                <Link
                  href="/super-admin/account"
                  className="text-sm font-medium text-slate-600 transition-colors hover:text-violet-700"
                >
                  {t("title")}
                </Link>
                <SuperAdminSignOutButton />
              </div>
            </div>
          </header>
          <div className="flex flex-1 flex-col">{children}</div>
        </div>
      </ConfirmDialogProvider>
    </SuperAdminAuthProvider>
  );
}
