/**
 * Shared currency / timezone constants — FE-029.
 *
 * This module is the single source of truth for the currency list and the
 * IANA timezone list used by the Workspace Settings screen (FE-029) AND the
 * Super Admin agency-creation form (FIX-053). Do NOT duplicate these lists
 * elsewhere; import from here.
 */

export interface CurrencyOption {
  code: string;
  label: string;
}

// ~20 common ISO 4217 codes, VND first (FE-029 / D6).
export const CURRENCIES: CurrencyOption[] = [
  { code: "VND", label: "VND — Vietnamese Dong" },
  { code: "USD", label: "USD — US Dollar" },
  { code: "EUR", label: "EUR — Euro" },
  { code: "GBP", label: "GBP — British Pound" },
  { code: "JPY", label: "JPY — Japanese Yen" },
  { code: "SGD", label: "SGD — Singapore Dollar" },
  { code: "AUD", label: "AUD — Australian Dollar" },
  { code: "CNY", label: "CNY — Chinese Yuan" },
  { code: "KRW", label: "KRW — South Korean Won" },
  { code: "THB", label: "THB — Thai Baht" },
  { code: "HKD", label: "HKD — Hong Kong Dollar" },
  { code: "CAD", label: "CAD — Canadian Dollar" },
  { code: "CHF", label: "CHF — Swiss Franc" },
  { code: "INR", label: "INR — Indian Rupee" },
  { code: "IDR", label: "IDR — Indonesian Rupiah" },
  { code: "MYR", label: "MYR — Malaysian Ringgit" },
  { code: "PHP", label: "PHP — Philippine Peso" },
  { code: "NZD", label: "NZD — New Zealand Dollar" },
  { code: "SEK", label: "SEK — Swedish Krona" },
  { code: "NOK", label: "NOK — Norwegian Krone" },
];

export function getTimezones(): string[] {
  try {
    // Intl.supportedValuesOf is available in modern runtimes.
    const fn = (Intl as unknown as { supportedValuesOf?: (key: string) => string[] }).supportedValuesOf;
    if (typeof fn === "function") {
      return fn("timeZone");
    }
  } catch {
    // fall through
  }
  return ["UTC", "Asia/Ho_Chi_Minh", "America/New_York", "Europe/London"];
}
