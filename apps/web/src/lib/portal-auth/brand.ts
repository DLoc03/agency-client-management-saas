/**
 * Portal brand colour derivation (BE-021, DEC-039).
 *
 * The agency's brand colour arrives on the Portal session payload
 * (`agency.brand_color`, a #RRGGBB hex or null). The Portal theme
 * runs on three CSS variables scoped to `.portal-scope`:
 * `--brand` (the colour itself), `--brand-hover` (a darker shade
 * for hover states) and `--brand-tint` (the colour at 10% alpha
 * for soft fills). Only the base colour is stored server-side; the
 * other two are derived here so every surface stays consistent.
 *
 * Derivation: hover scales each RGB channel by 0.78 (a uniform
 * darkening that preserves hue); tint re-emits the colour in
 * `rgb(r g b / 0.1)` form. When the agency has no brand colour the
 * helpers return null and the stylesheet defaults apply — the
 * default brand's hover/tint in globals.css were hand-picked, so
 * the un-branded Portal looks exactly as before.
 */

const HEX_PATTERN = /^#[0-9A-Fa-f]{6}$/;

/** The colour itself when it is a valid #RRGGBB hex, else null. */
export function parseBrandColor(value: string | null | undefined): string | null {
  if (!value || !HEX_PATTERN.test(value)) return null;
  return value.toLowerCase();
}

function channels(hex: string): [number, number, number] {
  return [
    parseInt(hex.slice(1, 3), 16),
    parseInt(hex.slice(3, 5), 16),
    parseInt(hex.slice(5, 7), 16),
  ];
}

function toHexChannel(n: number): string {
  return Math.max(0, Math.min(255, Math.round(n))).toString(16).padStart(2, "0");
}

/** Darker hover shade: each RGB channel scaled by 0.78. */
export function brandHover(hex: string): string {
  const [r, g, b] = channels(hex);
  return `#${toHexChannel(r * 0.78)}${toHexChannel(g * 0.78)}${toHexChannel(b * 0.78)}`;
}

/** Soft fill: the colour at 10% alpha, CSS Color 4 rgb() form. */
export function brandTint(hex: string): string {
  const [r, g, b] = channels(hex);
  return `rgb(${r} ${g} ${b} / 0.1)`;
}

export interface BrandVars {
  "--brand": string;
  "--brand-hover": string;
  "--brand-tint": string;
}

/** The three CSS variables for a stored brand colour, or null. */
export function brandVars(value: string | null | undefined): BrandVars | null {
  const hex = parseBrandColor(value);
  if (!hex) return null;
  return {
    "--brand": hex,
    "--brand-hover": brandHover(hex),
    "--brand-tint": brandTint(hex),
  };
}
