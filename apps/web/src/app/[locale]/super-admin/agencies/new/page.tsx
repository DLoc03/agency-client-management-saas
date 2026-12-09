"use client";

import { useRouter } from "@/i18n/routing";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { PasswordInput } from "@/components/ui/PasswordInput";
import { createSuperAdminAgency } from "@/lib/super-admin";
import { CURRENCIES, getTimezones } from "@/lib/settings/currency-timezone";
import { Select } from "@/components/ui/Select";
import { zodResolver } from "@hookform/resolvers/zod";
import { useEffect, useRef, useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

function buildSchema(t: ReturnType<typeof useTranslations<"SuperAdmin.agencyNew">>) {
  return z.object({
    name: z.string().min(1, t("errors.nameRequired")).max(255),
    slug: z
      .string()
      .min(1, t("errors.slugRequired"))
      .regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, t("errors.slugInvalid")),
    base_currency: z.string().length(3, t("errors.currencyInvalid")),
    timezone: z.string().min(1, t("errors.timezoneRequired")),
    owner_name: z.string().min(1, t("errors.ownerNameRequired")).max(255),
    owner_email: z.string().min(1, t("errors.emailRequired")).email(t("errors.emailInvalid")),
    owner_password: z.string().min(8, t("errors.passwordMinLength")),
  });
}

type FormValues = z.infer<ReturnType<typeof buildSchema>>;


function slugify(input: string): string {
  const normalized = input.normalize("NFD").replace(/[\u0300-\u036f]/g, "");
  const noDiacritics = normalized.replace(/đ/g, "d").replace(/Đ/g, "D");
  return noDiacritics
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/-+/g, "-")
    .replace(/^-+|-+$/g, "");
}

export default function SuperAdminNewAgencyPage() {
  const t = useTranslations("SuperAdmin.agencyNew");
  const router = useRouter();
  const schema = buildSchema(t);
  const [formError, setFormError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    setError,
    setValue,
    watch,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    // PO decision (2026-11-30): most agencies created here are Vietnamese,
    // so the form starts at VND + Asia/Ho_Chi_Minh; both stay changeable
    // through the dropdowns.
    defaultValues: { base_currency: "VND", timezone: "Asia/Ho_Chi_Minh" },
  });

  const [slugTouched, setSlugTouched] = useState(false);
  const autoFillingRef = useRef(false);
  const nameValue = watch("name");
  const slugValue = watch("slug");

  useEffect(() => {
    if (slugTouched) return;
    const generated = slugify(nameValue || "");
    if (generated !== (slugValue || "")) {
      autoFillingRef.current = true;
      setValue("slug", generated, { shouldValidate: true });
      autoFillingRef.current = false;
    }
  }, [nameValue, slugTouched, setValue, slugValue]);

  const onSubmit = async (values: FormValues) => {
    setFormError(null);
    try {
      const agency = await createSuperAdminAgency({
        name: values.name,
        slug: values.slug,
        base_currency: values.base_currency,
        timezone: values.timezone,
        owner: {
          name: values.owner_name,
          email: values.owner_email,
          password: values.owner_password,
        },
      });
      router.push(`/super-admin/agencies/${agency.id}`);
    } catch (e) {
      const err = e as Error & { code?: string; details?: Record<string, string[]> | null };
      if (err.code === "VALIDATION_FAILED" && err.details) {
        const d = err.details;
        const fieldMap: Record<string, keyof FormValues> = {
          name: "name",
          slug: "slug",
          base_currency: "base_currency",
          timezone: "timezone",
          "owner.name": "owner_name",
          "owner.email": "owner_email",
          "owner.password": "owner_password",
        };
        let mapped = false;
        for (const [key, field] of Object.entries(fieldMap)) {
          if (d[key]) {
            setError(field, { message: t("errors.validationFailed") });
            mapped = true;
          }
        }
        if (!mapped) setFormError(t("errors.validationFailed"));
      } else {
        setFormError(t("errors.createFailed"));
      }
    }
  };

  return (
    <div className="mx-auto w-full max-w-2xl px-6 py-8">
      <h1 className="text-2xl font-bold tracking-tight">{t("title")}</h1>
      <p className="mb-6 text-sm text-muted-foreground">{t("subtitle")}</p>

      {formError && (
        <div role="alert" className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
          {formError}
        </div>
      )}

      <form onSubmit={handleSubmit(onSubmit)} noValidate className="flex flex-col gap-5 rounded-lg border border-border bg-card p-6 shadow-sm">
        <div className="flex flex-col gap-1.5">
          <label htmlFor="name" className="text-sm font-medium">{t("fields.name")}</label>
          <input id="name" className="rounded-lg border border-input bg-white px-3.5 py-2.5 text-sm" placeholder={t("placeholders.name")} {...register("name")} />
          {errors.name && <p className="text-xs text-red-600">{errors.name.message}</p>}
        </div>
        <div className="flex flex-col gap-1.5">
          <label htmlFor="slug" className="text-sm font-medium">{t("fields.slug")}</label>
          <input
            id="slug"
            className="rounded-lg border border-input bg-white px-3.5 py-2.5 text-sm"
            placeholder={t("placeholders.slug")}
            {...register("slug", {
              onChange: (e) => {
                if (autoFillingRef.current) return;
                const v = e.target.value;
                if (v.trim() === "") setSlugTouched(false);
                else setSlugTouched(true);
              },
            })}
          />
          {errors.slug && <p className="text-xs text-red-600">{errors.slug.message}</p>}
        </div>
        <div className="grid grid-cols-2 gap-4">
          <div className="flex flex-col gap-1.5">
            <label htmlFor="base_currency" className="text-sm font-medium">{t("fields.baseCurrency")}</label>
            <Select
              id="base_currency"
              value={watch("base_currency") ?? ""}
              onValueChange={(v) => setValue("base_currency", v, { shouldValidate: true })}
              options={CURRENCIES.map((c) => ({ value: c.code, label: c.label }))}
              placeholder={t("fields.baseCurrency")}
              className="w-full"
            />
            {errors.base_currency && <p className="text-xs text-red-600">{errors.base_currency.message}</p>}
          </div>
          <div className="flex flex-col gap-1.5">
            <label htmlFor="timezone" className="text-sm font-medium">{t("fields.timezone")}</label>
            <Select
              id="timezone"
              value={watch("timezone") ?? ""}
              onValueChange={(v) => setValue("timezone", v, { shouldValidate: true })}
              options={getTimezones().map((tz) => ({ value: tz, label: tz }))}
              placeholder={t("fields.timezone")}
              className="w-full"
            />
            {errors.timezone && <p className="text-xs text-red-600">{errors.timezone.message}</p>}
          </div>
        </div>

        <div className="border-t border-border pt-4">
          <h2 className="mb-3 text-sm font-semibold">{t("ownerTitle")}</h2>
          <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-1.5">
              <label htmlFor="owner_name" className="text-sm font-medium">{t("fields.ownerName")}</label>
              <input id="owner_name" className="rounded-lg border border-input bg-white px-3.5 py-2.5 text-sm" placeholder={t("placeholders.ownerName")} {...register("owner_name")} />
              {errors.owner_name && <p className="text-xs text-red-600">{errors.owner_name.message}</p>}
            </div>
            <div className="flex flex-col gap-1.5">
              <label htmlFor="owner_email" className="text-sm font-medium">{t("fields.ownerEmail")}</label>
              <input id="owner_email" type="email" className="rounded-lg border border-input bg-white px-3.5 py-2.5 text-sm" placeholder={t("placeholders.ownerEmail")} {...register("owner_email")} />
              {errors.owner_email && <p className="text-xs text-red-600">{errors.owner_email.message}</p>}
            </div>
            <div className="flex flex-col gap-1.5">
              <label htmlFor="owner_password" className="text-sm font-medium">{t("fields.ownerPassword")}</label>
              <PasswordInput id="owner_password" className="rounded-lg border border-input bg-white px-3.5 py-2.5 text-sm" {...register("owner_password")} />
              {errors.owner_password && <p className="text-xs text-red-600">{errors.owner_password.message}</p>}
            </div>
          </div>
        </div>

        <div className="flex justify-end gap-2">
          <button type="button" onClick={() => router.push("/super-admin/agencies")} className="rounded-md border border-border px-4 py-2 text-sm font-medium hover:bg-accent">
            {t("actions.cancel")}
          </button>
          <button
            type="submit"
            disabled={isSubmitting}
            className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground hover:opacity-90 disabled:opacity-50"
          >
            <Icon name="plus" className="h-4 w-4" /> {isSubmitting ? t("actions.creating") : t("actions.create")}
          </button>
        </div>
      </form>
    </div>
  );
}
