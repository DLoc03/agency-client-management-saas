import { getTranslations } from "next-intl/server";
import { SuperAdminLoginForm } from "@/components/super-admin/SuperAdminLoginForm";
import { Logo } from "@/components/shell/Logo";

export default async function SuperAdminLoginPage() {
  const t = await getTranslations("SuperAdmin.login");
  return (
    <main className="flex flex-1 items-center justify-center px-4 py-10">
      <div className="w-full max-w-[392px] rounded-2xl border border-border bg-card px-8 py-9 shadow-sm">
        <div className="mb-7 text-center">
          <Logo variant="violet" className="mx-auto h-11 w-11" />
          <h1 className="mt-5 text-[21px] font-extrabold tracking-tight">{t("heading")}</h1>
          <p className="mt-1.5 text-sm text-muted-foreground">{t("subtitle")}</p>
        </div>
        <SuperAdminLoginForm />
      </div>
    </main>
  );
}
