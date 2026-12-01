export const SEARCHABLE_THRESHOLD = 10;

export function normalizeForSearch(text: string): string {
  return text
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .replace(/đ/g, "d")
    .replace(/Đ/g, "D")
    .toLowerCase()
    .replace(/[\s_\-.,/]+/g, " ")
    .trim();
}

export function filterOptions<T extends { label: string }>(options: readonly T[], query: string): T[] {
  const q = normalizeForSearch(query);
  if (!q) return [...options];
  return options.filter((o) => normalizeForSearch(o.label).includes(q));
}
