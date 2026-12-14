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
 * `rgb(r g b / 0.1)` form. FE-053 (FE-044 brand-white guard): two
 * contrast-safe companions join the set — `--brand-on` is the text
 * colour that sits ON a brand fill (white, or dark slate when the
 * brand is too light for white text) and `--brand-ink` is the brand
 * darkened until it reads on white (text, icons, borders, rings).
 * A white/near-white brand therefore stays visible everywhere
 * instead of vanishing into the page. When the agency has no brand colour the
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

/** WCAG relative luminance of a #RRGGBB hex (0 black … 1 white). */
export function relativeLuminance(hex: string): number {
  const linear = channels(hex).map((c) => {
    const v = c / 255;
    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}

/** WCAG contrast ratio between two #RRGGBB hexes (1 … 21). */
export function contrastRatio(a: string, b: string): number {
  const [hi, lo] = [relativeLuminance(a), relativeLuminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

const ON_DARK = "#0f172a"; // slate-900 — text on a light brand fill

/**
 * Text colour on top of a brand fill: white while it keeps a
 * readable contrast, dark slate once the brand gets too light
 * (white/yellow brands, FE-044).
 */
export function brandOn(hex: string): string {
  return contrastRatio(hex, "#ffffff") >= 3.5 ? "#ffffff" : ON_DARK;
}

/**
 * The brand as foreground on white: unchanged while it already
 * reads (contrast ≥ 4.5), otherwise darkened in 0.85 steps —
 * hue preserved — until it does. Pure white lands on a mid grey.
 */
export function brandInk(hex: string): string {
  let current = hex;
  for (let i = 0; i < 24 && contrastRatio(current, "#ffffff") < 4.5; i++) {
    const [r, g, b] = channels(current);
    current = `#${toHexChannel(r * 0.85)}${toHexChannel(g * 0.85)}${toHexChannel(b * 0.85)}`;
  }
  return current;
}

export interface BrandVars {
  "--brand": string;
  "--brand-hover": string;
  "--brand-tint": string;
  "--brand-on": string;
  "--brand-ink": string;
}

/** The three CSS variables for a stored brand colour, or null. */
export function brandVars(value: string | null | undefined): BrandVars | null {
  const hex = parseBrandColor(value);
  if (!hex) return null;
  return {
    "--brand": hex,
    "--brand-hover": brandHover(hex),
    "--brand-tint": brandTint(hex),
    "--brand-on": brandOn(hex),
    "--brand-ink": brandInk(hex),
  };
}
