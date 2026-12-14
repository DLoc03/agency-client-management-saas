import { Icon } from "@/components/shell/Icon";
import type { StatusTone } from "./StatusDot";

/**
 * CardIcon — FE-039 (PO request at the FE-038 acceptance,
 * 2026-12-09): the one leading-icon treatment for Portal stat /
 * report cards, so the surface reads livelier without drifting.
 * A rounded-square box in a soft tint, the icon stroked in the
 * matching semantic tone — the same tone language as StatusDot
 * (action orange / progress blue / done green / idle grey), plus
 * "brand" for finance and other agency-branded figures, which
 * follows the viewed agency's --brand / --brand-tint variables.
 * Purely decorative: the icon itself is aria-hidden and the box
 * carries no label of its own.
 *
 * Two sizes: "md" (40px box, 20px icon) leads the primary action
 * cards on the overview; "sm" (32px box, 16px icon) sits beside
 * side-column block headings on both pages.
 */
export type CardIconTone = StatusTone | "brand";

const boxTone: Record<CardIconTone, string> = {
  action: "bg-orange-100 text-orange-600",
  progress: "bg-blue-100 text-blue-600",
  done: "bg-green-100 text-green-600",
  idle: "bg-slate-100 text-slate-500",
  brand: "bg-[var(--brand-tint)] text-[var(--brand-ink)]",
};

export function CardIcon({
  icon,
  tone,
  size = "md",
}: {
  icon: string;
  tone: CardIconTone;
  size?: "md" | "sm";
}) {
  return (
    <span
      aria-hidden
      className={`flex shrink-0 items-center justify-center ${
        size === "md" ? "h-10 w-10 rounded-[10px]" : "h-8 w-8 rounded-lg"
      } ${boxTone[tone]}`}
    >
      <Icon name={icon} className={size === "md" ? "h-5 w-5" : "h-4 w-4"} />
    </span>
  );
}
