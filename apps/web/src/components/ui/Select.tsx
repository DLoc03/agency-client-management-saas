"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { filterOptions, SEARCHABLE_THRESHOLD } from "@/lib/select";

export type SelectOption = {
  value: string;
  label: string;
};

type SelectProps = {
  value: string;
  onValueChange: (value: string) => void;
  options: SelectOption[];
  placeholder?: string;
  disabled?: boolean;
  className?: string;
  id?: string;
  ariaLabel?: string;
};

/**
 * Dropdown in the shadcn/ui style (button + listbox popover), built on the
 * app design tokens. Replaces native <select> elements, whose rendering the
 * Product Owner found too plain and inconsistent across platforms.
 */
export function Select({
  value,
  onValueChange,
  options,
  placeholder,
  disabled = false,
  className = "",
  id,
  ariaLabel,
}: SelectProps) {
  const t = useTranslations("Common");
  const [open, setOpen] = useState(false);
  const [highlighted, setHighlighted] = useState(0);
  const [query, setQuery] = useState("");
  const rootRef = useRef<HTMLDivElement>(null);
  const buttonRef = useRef<HTMLButtonElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);

  const hasMatchingOption = options.some((o) => o.value === value);

  const allOptions = useMemo<SelectOption[]>(() => {
    if (value && !hasMatchingOption) return [...options, { value, label: value }];
    return options;
  }, [options, value, hasMatchingOption]);

  const searchable = options.length > SEARCHABLE_THRESHOLD;

  const filtered = useMemo<SelectOption[]>(
    () => (searchable ? filterOptions(allOptions, query) : allOptions),
    [searchable, allOptions, query],
  );

  const selected = allOptions.find((o) => o.value === value);
  const selectedLabel = selected ? selected.label : value ? value : "";

  const close = () => {
    setOpen(false);
    setQuery("");
  };

  useEffect(() => {
    if (!open) return;
    const onPointerDown = (e: MouseEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node)) {
        close();
      }
    };
    document.addEventListener("mousedown", onPointerDown);
    return () => document.removeEventListener("mousedown", onPointerDown);
  }, [open]);

  useEffect(() => {
    if (!open) return;
    setQuery("");
    const idx = allOptions.findIndex((o) => o.value === value);
    setHighlighted(idx >= 0 ? idx : 0);
    if (searchable) searchRef.current?.focus();
  }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    setHighlighted(0);
  }, [query]);

  const choose = (option: SelectOption) => {
    onValueChange(option.value);
    close();
    if (searchable) buttonRef.current?.focus();
  };

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (disabled) return;
    const inSearch = e.target === searchRef.current;
    if (!open) {
      if (e.key === "ArrowDown" || e.key === "ArrowUp" || e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        setOpen(true);
      }
      return;
    }
    if (e.key === "Escape") {
      e.preventDefault();
      close();
      if (inSearch) buttonRef.current?.focus();
    } else if (e.key === "ArrowDown") {
      e.preventDefault();
      setHighlighted((h) => Math.min(h + 1, filtered.length - 1));
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setHighlighted((h) => Math.max(h - 1, 0));
    } else if (e.key === "Enter") {
      e.preventDefault();
      const option = filtered[highlighted];
      if (option) choose(option);
    } else if (e.key === " " && !inSearch) {
      e.preventDefault();
      const option = filtered[highlighted];
      if (option) choose(option);
    } else if (e.key === "Tab") {
      close();
    }
  };

  const renderOption = (option: SelectOption, i: number) => {
    const isSelected = option.value === value;
    return (
      <div
        key={option.value}
        role="option"
        aria-selected={isSelected}
        onMouseEnter={() => setHighlighted(i)}
        onClick={() => choose(option)}
        className={`relative flex w-full cursor-pointer select-none items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-sm ${
          i === highlighted ? "bg-accent text-accent-foreground" : ""
        } ${isSelected ? "font-medium" : ""}`}
      >
        <span className="truncate">{option.label}</span>
        {isSelected && (
          <svg
            aria-hidden="true"
            className="h-4 w-4 shrink-0"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
          >
            <path d="M20 6 9 17l-5-5" />
          </svg>
        )}
      </div>
    );
  };

  return (
    <div ref={rootRef} className={`relative ${className}`}>
      <button
        ref={buttonRef}
        type="button"
        id={id}
        disabled={disabled}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-label={ariaLabel}
        onClick={() => !disabled && (open ? close() : setOpen(true))}
        onKeyDown={onKeyDown}
        className="flex h-10 w-full items-center justify-between gap-2 whitespace-nowrap rounded-md border border-border bg-background px-3 py-2 text-sm text-foreground shadow-sm transition-colors hover:bg-accent/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
      >
        <span className={`truncate ${selected ? "" : "text-muted-foreground"}`}>
          {selected ? selectedLabel : placeholder ?? ""}
        </span>
        <svg
          aria-hidden="true"
          className="h-4 w-4 shrink-0 opacity-50"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          strokeLinecap="round"
          strokeLinejoin="round"
        >
          <path d="m6 9 6 6 6-6" />
        </svg>
      </button>
      {open && (
        <div className="absolute left-0 top-full z-50 mt-1 w-full min-w-[8rem] overflow-hidden rounded-md border border-border bg-card text-card-foreground shadow-md">
          {searchable && (
            <div className="border-b border-border p-1">
              <input
                ref={searchRef}
                type="text"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                onKeyDown={onKeyDown}
                placeholder={t("select.searchPlaceholder")}
                aria-label={t("select.searchPlaceholder")}
                autoComplete="off"
                className="w-full rounded-sm border border-input bg-background px-2 py-1.5 text-sm text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              />
            </div>
          )}
          <div role="listbox" className="max-h-60 overflow-auto p-1">
            {filtered.length === 0 ? (
              <div role="status" className="px-2 py-1.5 text-sm text-muted-foreground">
                {t("select.noResults")}
              </div>
            ) : (
              filtered.map(renderOption)
            )}
          </div>
        </div>
      )}
    </div>
  );
}
