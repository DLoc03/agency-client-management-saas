import { expireSessionIfUnauthorized } from "@/lib/auth/session-expired";

/** Statuses whose invoice may be downloaded (DEC-036 D3). */
export const DOWNLOADABLE_INVOICE_STATUSES = ["sent", "overdue", "paid"] as const;

export function isInvoiceDownloadable(status: string): boolean {
  return (DOWNLOADABLE_INVOICE_STATUSES as readonly string[]).includes(status);
}

/** Read the filename from a Content-Disposition header (RFC 6266). */
function filenameFromDisposition(
  disposition: string | null,
  fallback: string,
): string {
  if (!disposition) return fallback;
  const utf8 = /filename\*=UTF-8''([^;]+)/i.exec(disposition);
  if (utf8?.[1]) {
    try {
      return decodeURIComponent(utf8[1].trim());
    } catch {
      // Malformed percent-encoding: fall through to the plain parameter.
    }
  }
  const plain = /filename="?([^";]+)"?/i.exec(disposition);
  if (plain?.[1]) return plain[1].trim();
  return fallback;
}

/**
 * Download a Portal invoice PDF through the BFF. The browser gets the
 * backend-provided filename (falling back to `<number>.pdf`), and a dead
 * portal session on 401 is reported to the shared expiry bus. Throws on
 * any non-2xx so the caller can show a localized, in-place error.
 */
export async function downloadPortalInvoicePdf(
  id: number,
  invoiceNumber: string,
): Promise<void> {
  const path = `/api/portal/invoices/${id}/pdf`;
  const res = await fetch(path, { headers: { Accept: "application/pdf" } });
  expireSessionIfUnauthorized("portal", res.status, path);
  if (!res.ok) throw new Error(`PDF download failed (${res.status})`);

  const fallback = invoiceNumber
    ? `${invoiceNumber}.pdf`
    : `invoice-${id}.pdf`;
  const filename = filenameFromDisposition(
    res.headers.get("content-disposition"),
    fallback,
  );

  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = filename;
  document.body.appendChild(anchor);
  anchor.click();
  document.body.removeChild(anchor);
  URL.revokeObjectURL(url);
}
