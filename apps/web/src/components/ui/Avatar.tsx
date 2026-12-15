"use client";

import { useEffect, useState } from "react";

/**
 * Default user avatar (FE-012): the initial of the person's LAST name
 * word (Vietnamese name order: the given name comes last) on a colored
 * disc. The color is picked deterministically from a palette by the
 * user's id (or name), so the same person always gets the same color —
 * it makes people recognizable next to small names in lists.
 */

const PALETTE = [
  "bg-violet-100 text-violet-700",
  "bg-emerald-100 text-emerald-700",
  "bg-sky-100 text-sky-700",
  "bg-amber-100 text-amber-700",
  "bg-rose-100 text-rose-700",
  "bg-indigo-100 text-indigo-700",
  "bg-teal-100 text-teal-700",
  "bg-orange-100 text-orange-700",
];

function hashSeed(value: string): number {
  let h = 0;
  for (let i = 0; i < value.length; i++) {
    h = (h * 31 + value.charCodeAt(i)) >>> 0;
  }
  return h;
}

export type AvatarSurface = "app" | "portal" | "platform" | "platform-account";

/** BFF stream path for a member avatar on each surface (FE-059). */
export function memberAvatarPath(surface: AvatarSurface, userId: number): string {
  switch (surface) {
    case "portal":
      return `/api/portal/users/${userId}/avatar`;
    case "platform":
      return `/api/platform/users/${userId}/avatar`;
    case "platform-account":
      return `/api/platform/accounts/${userId}/avatar`;
    default:
      return `/api/users/${userId}/avatar`;
  }
}

export function Avatar({
  name,
  seed,
  className = "h-8 w-8 text-xs",
  src,
  userId,
  surface = "app",
}: {
  name: string;
  seed?: string | number;
  className?: string;
  /** FE-053: profile picture URL; falls back to the initial disc. */
  src?: string | null;
  /**
   * FE-059: identity id whose profile picture streams through the
   * surface BFF; a 404 (no picture set) falls back to the initial
   * disc, so member avatars stay in sync everywhere they render.
   */
  userId?: number | null;
  surface?: AvatarSurface;
}) {
  const resolvedSrc = src ?? (userId ? memberAvatarPath(surface, userId) : null);
  const [failed, setFailed] = useState(false);
  useEffect(() => setFailed(false), [resolvedSrc]);
  if (resolvedSrc && !failed) {
    return (
      // eslint-disable-next-line @next/next/no-img-element
      <img
        src={resolvedSrc}
        alt=""
        onError={() => setFailed(true)}
        className={`shrink-0 rounded-full object-cover ${className}`}
      />
    );
  }
  const words = name.trim().split(/\s+/).filter(Boolean);
  const lastWord = words[words.length - 1] ?? "?";
  const initial = lastWord.charAt(0).toUpperCase();
  const color = PALETTE[hashSeed(String(seed ?? name)) % PALETTE.length];

  return (
    <span
      aria-hidden="true"
      className={`flex shrink-0 items-center justify-center rounded-full font-semibold ${color} ${className}`}
    >
      {initial}
    </span>
  );
}
