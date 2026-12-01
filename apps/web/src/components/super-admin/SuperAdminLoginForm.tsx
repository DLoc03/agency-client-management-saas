"use client";

import { Icon } from "@/components/shell/Icon";
import { PasswordInput } from "@/components/ui/PasswordInput";
import { useSuperAdminAuth } from "@/lib/super-admin";
import { useMounted } from "@/lib/auth/use-mounted";
import { zodResolver } from "@hookform/resolvers/zod";
import { useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

type ErrorCode = "INVALID_CREDENTIALS" | "UNKNOWN";

function buildSchema(t: ReturnType<typeof useTranslations<"SuperAdmin.login">>) {
  return z.object({
    email: z.string().min(1, t("errors.emailRequired")).email(t("errors.emailInvalid")),
    password: z.string().min(1, t("errors.passwordRequired")).min(8, t("errors.passwordMinLength")),
  });
}

type FormValues = z.infer<ReturnType<typeof buildSchema>>;

export function SuperAdminLoginForm() {
  const t = useTranslations("SuperAdmin.login");
  const schema = buildSchema(t);
  const { login } = useSuperAdminAuth();
  const router = useRouter();
  // FIX-071: block submission until hydration completes — a click
  // before that performs a native form submission (credentials in URL).
  const mounted = useMounted();
  const [serverError, setServerError] = useState<ErrorCode | null>(null);

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({ resolver: zodResolver(schema) });

  const onSubmit = async (values: FormValues) => {
    setServerError(null);
    const trimmed = { email: values.email.trim(), password: values.password.trim() };
    const result = await login(trimmed);
    if (result.success) {
      router.replace("/super-admin/agencies");
      return;
    }
    const code = result.code === "INVALID_CREDENTIALS" ? "INVALID_CREDENTIALS" : "UNKNOWN";
    setServerError(code);
  };

  return (
    <form onSubmit={handleSubmit(onSubmit)} noValidate className="flex flex-col gap-5" aria-label={t("title")}>
      {serverError && (
        <div role="alert" aria-live="assertive" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
          {t(`errors.${serverError}`)}
        </div>
      )}
      <div className="flex flex-col gap-1.5">
        <label htmlFor="sa-email" className="text-sm font-medium">{t("emailLabel")}</label>
        <input
          id="sa-email"
          type="email"
          autoComplete="email"
          placeholder={t("emailPlaceholder")}
          aria-invalid={!!errors.email}
          className={[
            "rounded-lg border px-3.5 py-2.5 text-sm shadow-sm outline-none transition",
            "placeholder:text-muted-foreground focus:ring-2",
            errors.email ? "border-red-400 focus:ring-red-300" : "border-input bg-background focus:border-primary focus:ring-primary/25",
          ].join(" ")}
          {...register("email")}
        />
        {errors.email && <p role="alert" className="text-xs text-red-600">{errors.email.message}</p>}
      </div>
      <div className="flex flex-col gap-1.5">
        <label htmlFor="sa-password" className="text-sm font-medium">{t("passwordLabel")}</label>
        <PasswordInput
          id="sa-password"
          autoComplete="current-password"
          placeholder={t("passwordPlaceholder")}
          aria-invalid={!!errors.password}
          className={[
            "rounded-lg border px-3.5 py-2.5 text-sm shadow-sm outline-none transition",
            "placeholder:text-muted-foreground focus:ring-2",
            errors.password ? "border-red-400 focus:ring-red-300" : "border-input bg-background focus:border-primary focus:ring-primary/25",
          ].join(" ")}
          {...register("password")}
        />
        {errors.password && <p role="alert" className="text-xs text-red-600">{errors.password.message}</p>}
      </div>
      <button
        type="submit"
        disabled={!mounted || isSubmitting}
        className={[
          "inline-flex items-center justify-center gap-2 mt-1 rounded-lg px-4 py-2.5 text-sm font-semibold text-white transition",
          "focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2",
          isSubmitting ? "cursor-not-allowed bg-primary/60" : "bg-primary hover:opacity-90 active:opacity-95",
        ].join(" ")}
      ><Icon name="arrow-right" className="h-4 w-4" /> {isSubmitting ? t("submitting") : t("submit")}</button>
    </form>
  );
}
