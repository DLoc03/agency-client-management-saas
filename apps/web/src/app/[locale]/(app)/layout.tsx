import type { Metadata } from "next";
import type { ReactNode } from "react";
import { AppShell } from "@/components/shell/AppShell";
import { ConfirmDialogProvider } from "@/components/ui/ConfirmDialog";

// FIX-067: staff surface favicon — violet #7B61FF.
export const metadata: Metadata = {
  icons: { icon: "/favicon-violet.svg" },
};

export default function InternalAppLayout({ children }: { children: ReactNode }) {
  return (
    <ConfirmDialogProvider>
      <AppShell>{children}</AppShell>
    </ConfirmDialogProvider>
  );
}