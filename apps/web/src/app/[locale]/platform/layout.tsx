import type { Metadata } from "next";
import type { ReactNode } from "react";
import { PlatformAuthProvider } from "@/lib/platform";
import { ConfirmDialogProvider } from "@/components/ui/ConfirmDialog";

// FIX-067 / FE-040: Platform Console favicon — dark red #991B1B.
export const metadata: Metadata = {
  icons: { icon: "/favicon-red.svg" },
};

export default function PlatformLayout({ children }: { children: ReactNode }) {
  return (
    <PlatformAuthProvider>
      <ConfirmDialogProvider>
        <div className="min-h-screen bg-slate-50 text-slate-900">{children}</div>
      </ConfirmDialogProvider>
    </PlatformAuthProvider>
  );
}
