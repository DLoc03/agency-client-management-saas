"use client";

import { useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { useSuperAdminAuth } from "@/lib/super-admin";

// FIX-059: Super Admin previously had no sign-out control at all (logout
// only ran internally on a dead session). The header gains one here,
// guarded by the shared ConfirmDialog — same pattern as the Portal and
// Workspace sign-outs. Renders nothing without a session (login page).
export function SuperAdminSignOutButton() {
  const { session, logout } = useSuperAdminAuth();
  const confirm = useConfirm();
  const router = useRouter();
  const t = useTranslations("SuperAdmin.account");

  if (!session) return null;

  const handleSignOut = async () => {
    const ok = await confirm(t("signOutConfirmMessage"), {
      title: t("signOutConfirmTitle"),
      confirmLabel: t("signOut"),
      intent: "revoke",
      icon: "log-out",
    });
    if (!ok) return;
    await logout();
    router.replace("/super-admin/login");
  };

  return (
    <button
      type="button"
      onClick={handleSignOut}
      className="inline-flex cursor-pointer items-center gap-1.5 text-sm font-medium text-slate-600 transition-colors hover:text-violet-700"
    >
      <Icon name="log-out" className="h-4 w-4" />
      {t("signOut")}
    </button>
  );
}
