"use client";

import { useEffect } from "react";
import { usePortalAuth } from "@/lib/portal-auth";
import { brandVars } from "@/lib/portal-auth/brand";

/**
 * Applies the viewed agency's brand colour (BE-021) to the Portal
 * scope: when the session's agency carries a brand colour, the
 * three theme variables are set inline on the `.portal-scope`
 * element (inline styles beat the stylesheet defaults and inherit
 * into the whole subtree, header included). Without a brand colour
 * nothing is set — the globals.css defaults rule. On agency switch
 * the header reloads the page, so the bootstrap re-applies the new
 * agency's colour from scratch.
 */
export function PortalBrandVars() {
  const { session } = usePortalAuth();
  const vars = brandVars(session?.agency?.brand_color);

  useEffect(() => {
    const scope = document.querySelector<HTMLElement>(".portal-scope");
    if (!scope || !vars) return;
    scope.style.setProperty("--brand", vars["--brand"]);
    scope.style.setProperty("--brand-hover", vars["--brand-hover"]);
    scope.style.setProperty("--brand-tint", vars["--brand-tint"]);
    return () => {
      scope.style.removeProperty("--brand");
      scope.style.removeProperty("--brand-hover");
      scope.style.removeProperty("--brand-tint");
    };
  }, [vars]);

  return null;
}
