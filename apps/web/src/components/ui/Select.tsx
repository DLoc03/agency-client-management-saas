"use client";

import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";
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

type MenuPos = { left: number; width: number; top?: number; bottom?: number; listMaxHeight: number };

/**
 * Dropdown in the shadcn/ui style (button + listbox popover), built on the
 * app design tokens. Replaces native <select> elements, whose rendering the
 * Product Owner found too plain and inconsistent across platforms.
 *
 * The popover renders through a portal with fixed positioning (FE-046 PO
 * feedback, same pattern as ActionMenu FIX-020): an absolutely positioned
 * list inside a height-capped, scrolling dialog was clipped by the
 * dialog's scroll region and forced its scrollbar to show. The portal
 * escapes every clipping ancestor, follows the button on scroll/resize,
 * and flips upward when the viewport bottom is too close.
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
  const menuRef = useRef<HTMLDivElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);
  const [pos, setPos] = useState<MenuPos | null>(null);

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

  const close = useCallback(() => {
    setOpen(false);
    setPos(null);
    setQuery("");
  }, []);

  const place = useCallback(() => {
    const btn = buttonRef.current;
    if (!btn) return;
    const r = btn.getBoundingClientRect();
    const menuH = menuRef.current?.offsetHeight ?? 0;
    const below = window.innerHeight - r.bottom - 8;
    const above = r.top - 8;
    const flip = menuH > 0 && below < menuH && above > below;
    const available = Math.max(120, flip ? above : below);
    setPos({
      left: Math.max(8, Math.min(r.left, window.innerWidth - r.width - 8)),
      width: r.width,
      ...(flip
        ? { bottom: window.innerHeight - r.top + 4 }
        : { top: r.bottom + 4 }),
      // Cap the option list so the whole popover fits the chosen side;
      // the search row (when present) sits outside the scrolling list.
      listMaxHeight: Math.min(240, Math.max(96, available - (searchable ? 49 : 8))),
    });
  }, [searchable]);

  // Measure and position as soon as the (initially hidden) popover mounts,
  // and again when filtering changes its height.
  useLayoutEffect(() => {
    if (open) place();
  }, [open, place]);

  useEffect(() => {
    if (!open) return;
    const onPointerDown = (e: MouseEvent) => {
      const target = e.target as Node;
      if (
        rootRef.current && !rootRef.current.contains(target) &&
        menuRef.current && !menuRef.current.contains(target)
      ) {
        close();
      }
    };
    const onMove = () => place();
    document.addEventListener("mousedown", onPointerDown);
    window.addEventListener("scroll", onMove, true);
    window.addEventListener("resize", onMove);
    return () => {
      document.removeEventListener("mousedown", onPointerDown);
      window.removeEventListener("scroll", onMove, true);
      window.removeEventListener("resize", onMove);
    };
  }, [open, close, place]);

  useEffect(() => {
    if (!open) return;
    setQuery("");
    const idx = allOptions.findIndex((o) => o.value === value);
    setHighlighted(idx >= 0 ? idx : 0);
    if (searchable) searchRef.current?.focus();
  }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    setHighlighted(0);
    if (open) place();
  }, [query, open, place]);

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
        className={`relative flex w-full cursor-pointer select-none items-center justify-between gap-2 rounded-md px-2 py-1.5 text-sm ${
          i === highlighted ? "bg-primary/10" : ""
        } ${isSelected ? "font-medium" : ""}`}
      >
        <span className="truncate">{option.label}</span>
        {isSelected && (
          <svg
            aria-hidden="true"
            className="h-4 w-4 shrink-0 text-primary-text"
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
        className="flex h-10 w-full items-center justify-between gap-2 whitespace-nowrap rounded-lg border border-border bg-white px-3 py-2 text-sm text-foreground transition-colors hover:bg-accent/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-not-allowed disabled:opacity-50"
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
      {open &&
        createPortal(
        <div
          ref={menuRef}
          style={
            pos
              ? { left: pos.left, width: pos.width, top: pos.top, bottom: pos.bottom }
              : { left: 0, top: 0, visibility: "hidden" }
          }
          className="fixed z-[80] min-w-[8rem] overflow-hidden rounded-xl bg-card text-card-foreground shadow-soft-lg"
        >
          {searchable && (
            <div className="border-b border-slate-100 p-1">
              <input
                ref={searchRef}
                type="text"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                onKeyDown={onKeyDown}
                placeholder={t("select.searchPlaceholder")}
                aria-label={t("select.searchPlaceholder")}
                autoComplete="off"
                className="w-full rounded-md border border-input bg-white px-2 py-1.5 text-sm text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/30"
              />
            </div>
          )}
          <div role="listbox" style={{ maxHeight: pos?.listMaxHeight ?? 240 }} className="scrollbar-thin overflow-auto p-1">
            {filtered.length === 0 ? (
              <div role="status" className="px-2 py-1.5 text-sm text-muted-foreground">
                {t("select.noResults")}
              </div>
            ) : (
              filtered.map(renderOption)
            )}
          </div>
        </div>,
        document.body,
        )}
    </div>
  );
}
