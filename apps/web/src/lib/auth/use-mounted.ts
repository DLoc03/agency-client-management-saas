/**
 * useMounted — FIX-071
 * Returns false during SSR / first paint and true once the component
 * has mounted on the client (i.e. React hydration has completed).
 * Login forms gate their submit button on this: a form clicked before
 * hydration performs a NATIVE browser submission (page reloads, the
 * credentials land in the URL query), so the submit control must stay
 * disabled until the component is mounted.
 */

"use client";

import { useEffect, useState } from "react";

export function useMounted(): boolean {
  const [mounted, setMounted] = useState(false);
  useEffect(() => {
    setMounted(true);
  }, []);
  return mounted;
}
