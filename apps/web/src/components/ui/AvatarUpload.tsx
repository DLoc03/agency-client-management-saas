"use client";

/**
 * FE-053: profile-picture upload/remove block shared by the
 * Workspace profile and Platform account pages (Portal keeps its
 * brand-coloured variant from FE-052). Labels arrive via props so
 * each surface keeps its own i18n namespace; the caller owns the
 * API calls and session state.
 */

import { useEffect, useRef, useState } from "react";
import { Icon } from "@/components/shell/Icon";
import { Avatar } from "./Avatar";

export interface AvatarUploadLabels {
  title: string;
  hint: string;
  upload: string;
  change: string;
  remove: string;
  uploading: string;
  invalid: string;
  error: string;
}

export function AvatarUpload({
  name,
  seed,
  imageSrc,
  hasAvatar,
  labels,
  accentClass,
  ringClass,
  onUpload,
  onRemove,
}: {
  name: string;
  seed?: string | number;
  imageSrc: string;
  hasAvatar: boolean;
  labels: AvatarUploadLabels;
  /** Primary button colour classes for the surface. */
  accentClass: string;
  /** Light ring around the picture, surface colour. */
  ringClass: string;
  onUpload: (file: File) => Promise<boolean>;
  onRemove: () => Promise<boolean>;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => setFailed(false), [imageSrc]);

  async function onFile(file: File | undefined) {
    if (!file) return;
    setError(null);
    if (!/^image\/(png|jpeg|webp)$/.test(file.type) || file.size > 5 * 1024 * 1024) {
      setError(labels.invalid);
      return;
    }
    setBusy(true);
    try {
      if (!(await onUpload(file))) setError(labels.error);
    } finally {
      setBusy(false);
      if (inputRef.current) inputRef.current.value = "";
    }
  }

  async function onRemoveClick() {
    setError(null);
    setBusy(true);
    try {
      if (!(await onRemove())) setError(labels.error);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div>
      <h2 className="text-lg font-semibold tracking-tight text-slate-900">{labels.title}</h2>
      <p className="mt-1 text-sm text-slate-500">{labels.hint}</p>
      <div className="mt-4 flex flex-wrap items-center gap-4">
        {hasAvatar && !failed ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={imageSrc}
            alt=""
            onError={() => setFailed(true)}
            className={`h-16 w-16 shrink-0 rounded-full object-cover ring-2 ${ringClass}`}
          />
        ) : (
          <Avatar name={name || "?"} seed={seed} className={`h-16 w-16 text-xl ring-2 ${ringClass}`} />
        )}
        <div className="flex flex-wrap items-center gap-2">
          <input
            ref={inputRef}
            type="file"
            accept="image/png,image/jpeg,image/webp"
            className="hidden"
            onChange={(e) => void onFile(e.target.files?.[0])}
          />
          <button
            type="button"
            disabled={busy}
            onClick={() => inputRef.current?.click()}
            className={`inline-flex w-full items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition disabled:opacity-60 sm:w-auto ${accentClass}`}
          >
            <Icon name="upload" className="h-4 w-4" />
            {busy ? labels.uploading : hasAvatar ? labels.change : labels.upload}
          </button>
          {hasAvatar && (
            <button
              type="button"
              disabled={busy}
              onClick={() => void onRemoveClick()}
              className="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm font-semibold text-red-700 transition hover:bg-red-100 disabled:opacity-60 sm:w-auto"
            >
              <Icon name="trash-2" className="h-4 w-4" />
              {labels.remove}
            </button>
          )}
        </div>
      </div>
      {error && (
        <p role="alert" className="mt-3 text-sm font-medium text-red-600">
          {error}
        </p>
      )}
    </div>
  );
}
