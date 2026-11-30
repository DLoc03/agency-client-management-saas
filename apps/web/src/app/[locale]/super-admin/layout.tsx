import type { ReactNode } from "react";
import { SuperAdminAuthProvider } from "@/lib/super-admin";
import { ConfirmDialogProvider } from "@/components/ui/ConfirmDialog";
import { Logo } from "@/components/shell/Logo";

export default function SuperAdminLayout({ children }: { children: ReactNode }) {
  return (
    <SuperAdminAuthProvider>
      <ConfirmDialogProvider>
        <div className="flex min-h-screen flex-col bg-slate-50 text-slate-900">
          <header className="border-b border-slate-200 bg-white">
            <div className="mx-auto flex max-w-6xl items-center gap-3 px-6 py-4">
              <Logo variant="violet" className="h-8 w-8" />
              <span className="text-lg font-bold tracking-tight text-slate-800">
                System Admin
              </span>
            </div>
          </header>
          <div className="flex flex-1 flex-col">{children}</div>
        </div>
      </ConfirmDialogProvider>
    </SuperAdminAuthProvider>
  );
}
