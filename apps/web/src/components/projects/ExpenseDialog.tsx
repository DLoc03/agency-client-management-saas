"use client";

import { useEffect, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/shell/Icon";
import { Select } from "@/components/ui/Select";
import { createProjectExpense, updateProjectExpense } from "@/lib/time/api";
import type {
  ExpenseCategory,
  ExpenseKind,
  ProjectExpense,
} from "@/lib/time/types";

const KINDS: ExpenseKind[] = ["pass_through", "internal"];
const CATEGORIES: ExpenseCategory[] = [
  "domain",
  "hosting",
  "stock",
  "printing",
  "outsourcing",
  "other",
];

/**
 * Create/edit one project expense (FE-049, DEC-041 RC-3). Amounts keep
 * the original currency beside the hand-entered conversion into the
 * agency base currency; the receipt rides multipart with the fields.
 */
export function ExpenseDialog({
  projectId,
  baseCurrency,
  expense,
  onClose,
  onSaved,
}: {
  projectId: number;
  baseCurrency: string;
  expense: ProjectExpense | null;
  onClose: () => void;
  onSaved: () => void;
}) {
  const t = useTranslations("Time");
  const [kind, setKind] = useState<ExpenseKind>(expense?.kind ?? "pass_through");
  const [category, setCategory] = useState<ExpenseCategory>(
    expense?.category ?? "other"
  );
  const [description, setDescription] = useState(expense?.description ?? "");
  const [amount, setAmount] = useState(expense ? String(Number(expense.amount)) : "");
  const [currency, setCurrency] = useState(expense?.currency ?? baseCurrency);
  const [converted, setConverted] = useState(
    expense && expense.currency !== baseCurrency
      ? String(Number(expense.converted_amount))
      : ""
  );
  const [markup, setMarkup] = useState(
    expense && Number(expense.markup_percent) > 0
      ? String(Number(expense.markup_percent))
      : ""
  );
  const [spentOn, setSpentOn] = useState(
    expense?.spent_on ?? new Date().toISOString().slice(0, 10)
  );
  const [receipt, setReceipt] = useState<File | null>(null);
  const fileRef = useRef<HTMLInputElement>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape" && !saving) onClose();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose, saving]);

  const parseNonNegative = (value: string): number | undefined => {
    if (value.trim() === "") return undefined;
    const n = Number(value);
    return Number.isFinite(n) && n >= 0 ? n : undefined;
  };

  const handleSave = async () => {
    const errors: Record<string, string> = {};
    if (!description.trim()) errors.description = t("expenses.errors.descriptionRequired");
    const amountValue = parseNonNegative(amount);
    if (amountValue === undefined) errors.amount = t("expenses.errors.amountInvalid");
    if (!/^[A-Za-z]{3}$/.test(currency.trim())) {
      errors.currency = t("expenses.errors.currencyInvalid");
    }
    let convertedValue: number | null = null;
    if (converted.trim() !== "") {
      const parsed = parseNonNegative(converted);
      if (parsed === undefined) errors.converted = t("expenses.errors.convertedInvalid");
      else convertedValue = parsed;
    }
    let markupValue: number | null = null;
    if (markup.trim() !== "") {
      const parsed = parseNonNegative(markup);
      if (parsed === undefined || parsed > 1000) {
        errors.markup = t("expenses.errors.markupInvalid");
      } else markupValue = parsed;
    }
    if (!spentOn) errors.spentOn = t("expenses.errors.spentOnRequired");
    setFieldErrors(errors);
    if (Object.keys(errors).length > 0 || amountValue === undefined) return;

    setSaving(true);
    setFormError(null);
    try {
      const payload = {
        kind,
        category,
        description: description.trim(),
        amount: amountValue,
        currency: currency.trim().toUpperCase(),
        converted_amount: convertedValue,
        markup_percent: markupValue,
        spent_on: spentOn,
      };
      if (expense) {
        await updateProjectExpense(projectId, expense.id, payload, receipt);
      } else {
        await createProjectExpense(projectId, payload, receipt);
      }
      onSaved();
      onClose();
    } catch (e) {
      const err = e as { status?: number; code?: string };
      setFormError(
        err.code === "EXPENSE_BILLED_LOCKED"
          ? t("expenses.errors.billedLocked")
          : err.status === 403
            ? t("expenses.errors.forbidden")
            : e instanceof Error
              ? e.message
              : t("expenses.errors.saveFailed")
      );
    } finally {
      setSaving(false);
    }
  };

  const inputCls =
    "w-full rounded-md border border-border bg-white px-3 py-2 text-sm tabular-nums";
  const labelCls = "block text-sm font-medium";
  const errorCls = "mt-1 text-xs text-red-600";
  const hintCls = "mt-1 text-xs text-muted-foreground";

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
      onClick={() => !saving && onClose()}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-label={expense ? t("expenses.dialog.editTitle") : t("expenses.dialog.createTitle")}
        className="scrollbar-thin relative max-h-[calc(100dvh-2rem)] w-full max-w-lg space-y-4 overflow-y-auto rounded-2xl bg-white p-6 shadow-soft-lg"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-start justify-between gap-3">
          <h2 className="text-base font-semibold">
            {expense ? t("expenses.dialog.editTitle") : t("expenses.dialog.createTitle")}
          </h2>
          <button
            type="button"
            onClick={onClose}
            disabled={saving}
            aria-label={t("actions.cancel")}
            className="shrink-0 rounded-md p-1 text-muted-foreground hover:bg-muted"
          >
            <Icon name="x" className="h-5 w-5" />
          </button>
        </div>

        {formError && (
          <div className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{formError}</div>
        )}

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label htmlFor="expense-kind" className={labelCls}>
              {t("expenses.fields.kind")} *
            </label>
            <Select
              id="expense-kind"
              value={kind}
              onValueChange={(v) => setKind(v as ExpenseKind)}
              options={KINDS.map((k) => ({ value: k, label: t(`expenses.kind.${k}`) }))}
              className="mt-1 w-full"
            />
          </div>
          <div>
            <label htmlFor="expense-category" className={labelCls}>
              {t("expenses.fields.category")} *
            </label>
            <Select
              id="expense-category"
              value={category}
              onValueChange={(v) => setCategory(v as ExpenseCategory)}
              options={CATEGORIES.map((c) => ({
                value: c,
                label: t(`expenses.category.${c}`),
              }))}
              className="mt-1 w-full"
            />
          </div>
        </div>

        <div>
          <label htmlFor="expense-description" className={labelCls}>
            {t("expenses.fields.description")} *
          </label>
          <input
            id="expense-description"
            type="text"
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            placeholder={t("expenses.placeholders.description")}
            className={inputCls}
          />
          {fieldErrors.description && <p className={errorCls}>{fieldErrors.description}</p>}
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label htmlFor="expense-amount" className={labelCls}>
              {t("expenses.fields.amount")} *
            </label>
            <input
              id="expense-amount"
              type="number"
              min="0"
              step="any"
              inputMode="decimal"
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
              placeholder={t("expenses.placeholders.amount")}
              className={inputCls}
            />
            {fieldErrors.amount && <p className={errorCls}>{fieldErrors.amount}</p>}
          </div>
          <div>
            <label htmlFor="expense-currency" className={labelCls}>
              {t("expenses.fields.currency")} *
            </label>
            <input
              id="expense-currency"
              type="text"
              maxLength={3}
              value={currency}
              onChange={(e) => setCurrency(e.target.value.toUpperCase())}
              placeholder={t("expenses.placeholders.currency")}
              className={inputCls}
            />
            {fieldErrors.currency && <p className={errorCls}>{fieldErrors.currency}</p>}
          </div>
          <div>
            <label htmlFor="expense-converted" className={labelCls}>
              {t("expenses.fields.convertedAmount", { currency: baseCurrency })}
            </label>
            <input
              id="expense-converted"
              type="number"
              min="0"
              step="any"
              inputMode="decimal"
              value={converted}
              onChange={(e) => setConverted(e.target.value)}
              placeholder={t("expenses.placeholders.convertedAmount", {
                currency: baseCurrency,
              })}
              className={inputCls}
            />
            {fieldErrors.converted ? (
              <p className={errorCls}>{fieldErrors.converted}</p>
            ) : (
              <p className={hintCls}>
                {t("expenses.fields.convertedHint", { currency: baseCurrency })}
              </p>
            )}
          </div>
          <div>
            <label htmlFor="expense-spent-on" className={labelCls}>
              {t("expenses.fields.spentOn")} *
            </label>
            <input
              id="expense-spent-on"
              type="date"
              value={spentOn}
              onChange={(e) => setSpentOn(e.target.value)}
              className={inputCls}
            />
            {fieldErrors.spentOn && <p className={errorCls}>{fieldErrors.spentOn}</p>}
          </div>
        </div>

        {kind === "pass_through" && (
          <div>
            <label htmlFor="expense-markup" className={labelCls}>
              {t("expenses.fields.markup")}
            </label>
            <input
              id="expense-markup"
              type="number"
              min="0"
              max="1000"
              step="any"
              inputMode="decimal"
              value={markup}
              onChange={(e) => setMarkup(e.target.value)}
              placeholder={t("expenses.placeholders.markup")}
              className={inputCls}
            />
            {fieldErrors.markup ? (
              <p className={errorCls}>{fieldErrors.markup}</p>
            ) : (
              <p className={hintCls}>{t("expenses.fields.markupHint")}</p>
            )}
          </div>
        )}

        <div>
          <span className={labelCls}>{t("expenses.fields.receipt")}</span>
          <button
            type="button"
            onClick={() => fileRef.current?.click()}
            className="mt-1 flex w-full cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-border bg-muted/30 px-4 py-5 text-center transition-colors hover:border-primary/50 hover:bg-primary/5"
          >
            <Icon name="upload" className="h-6 w-6 text-muted-foreground" />
            <span className="mt-2 max-w-full truncate text-sm text-muted-foreground">
              {receipt
                ? receipt.name
                : expense?.has_receipt
                  ? t("expenses.dialog.currentReceipt", {
                      name: expense.receipt_name ?? "",
                    })
                  : t("expenses.fields.receiptHint")}
            </span>
            {expense?.has_receipt && !receipt && (
              <span className="mt-1 text-xs text-muted-foreground">
                {t("expenses.dialog.replaceReceipt")}
              </span>
            )}
          </button>
          <input
            ref={fileRef}
            type="file"
            className="hidden"
            onChange={(e) => {
              setReceipt(e.target.files?.[0] ?? null);
              e.target.value = "";
            }}
          />
        </div>

        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button
            type="button"
            onClick={onClose}
            disabled={saving}
            className="inline-flex w-full items-center justify-center rounded-md border border-border bg-white px-4 py-2 text-sm font-medium sm:w-auto"
          >
            {t("actions.cancel")}
          </button>
          <button
            type="button"
            onClick={handleSave}
            disabled={saving}
            className="inline-flex w-full items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-60 sm:w-auto"
          >
            <Icon name="check" className="h-4 w-4" />
            {t("actions.save")}
          </button>
        </div>
      </div>
    </div>
  );
}
