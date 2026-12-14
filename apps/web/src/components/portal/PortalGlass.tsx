import type { ReactNode } from "react";

// FE-052: the old glass surface joins the shared card language
// (§17) — white, no border, 16px radius, soft shadow, same as
// PortalCard. Kept as its own export so callers stay untouched.
export const portalGlassClass =
  "rounded-[var(--portal-card-radius)] bg-white shadow-[var(--portal-card-shadow)]";

export function PortalGlassCard({ className = "", children }: { className?: string; children: ReactNode }) {
  return <div className={`${portalGlassClass} ${className}`}>{children}</div>;
}

// FIX-074 + FIX-077: on phone widths the ring sits on its own
// full-width row, enlarged (FIX-077: max ~300px, one step down from
// ~360px; number scales up); from `sm` up it keeps its regular size
// (~104px). Progress uses the agency brand colour (FE-052). FIX-077: stroke ~1.5× thicker
// on mobile (15 vs 10); desktop stroke unchanged. The % inside stays
// readable; stroke never covers it.
export function PortalProgressRing({
  value,
  className = "w-full max-w-[300px] aspect-square sm:aspect-auto sm:h-32 sm:w-32 sm:max-w-none",
}: {
  value: number;
  className?: string;
}) {
  const percent = Math.max(0, Math.min(100, Math.round(value)));
  const radius = 52;
  const stroke = 10;
  const circumference = 2 * Math.PI * radius;
  // Responsive stroke-width via CSS class overrides the attribute.
  // Literal class names so the Tailwind scanner picks them up.
  const strokeClass = "stroke-[15] sm:stroke-[10]";

  return (
    <div className={`relative shrink-0 ${className}`}>
      <svg viewBox="0 0 120 120" className="h-full w-full -rotate-90" aria-hidden="true">
        <circle cx="60" cy="60" r={radius} fill="none" stroke="var(--brand-tint)" strokeWidth={stroke} className={strokeClass} />
        <circle
          cx="60"
          cy="60"
          r={radius}
          fill="none"
          stroke="var(--brand-ink)"
          strokeWidth={stroke}
          className={strokeClass}
          strokeLinecap="round"
          strokeDasharray={circumference}
          strokeDashoffset={circumference * (1 - percent / 100)}
        />
      </svg>
      <div className="absolute inset-0 flex items-center justify-center">
        <span className="text-4xl font-bold tracking-tight text-[var(--brand-ink)] sm:text-3xl">{percent}%</span>
      </div>
    </div>
  );
}
