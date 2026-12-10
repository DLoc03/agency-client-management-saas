import { getTranslations } from "next-intl/server";
import { PlatformLoginForm } from "@/components/platform/PlatformLoginForm";
import { Logo } from "@/components/shell/Logo";

export default async function PlatformLoginPage() {
  const t = await getTranslations("Platform.login");
  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-10">
      <div className="w-full max-w-[392px] rounded-2xl border border-slate-200 bg-white px-8 py-9 shadow-sm">
        <div className="mb-7 text-center">
          <Logo variant="red" className="mx-auto h-11 w-11" />
          <h1 className="mt-5 text-[21px] font-extrabold tracking-tight text-slate-900">{t("heading")}</h1>
          <p className="mt-1.5 text-sm text-slate-500">{t("subtitle")}</p>
        </div>
        <PlatformLoginForm />
      </div>
    </main>
  );
}

