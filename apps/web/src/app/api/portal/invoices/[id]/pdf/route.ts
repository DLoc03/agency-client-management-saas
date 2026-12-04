import { portalProxyToBackend } from "@/lib/bff/portal-proxy";
import { NextRequest } from "next/server";

type Ctx = { params: Promise<{ id: string }> };

/**
 * Portal invoice PDF (BE-019, DEC-036). Proxies to the client-scoped
 * backend route with the portal_token cookie. `binary` keeps the PDF
 * bytes intact and forwards the backend's Content-Disposition so the
 * browser downloads the server-provided `<number>.pdf` filename.
 */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { id } = await ctx.params;
  return portalProxyToBackend(request, `portal/invoices/${id}/pdf`, {
    binary: true,
  });
}
