import { proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ id: string; approvalId: string }> };
/**
 * AP-5 acceptance-record PDF (BE-037, DEC-042). Streaming proxy so
 * the PDF bytes and the backend's localized Content-Disposition
 * filename survive intact; a pending request's localized 422 JSON
 * passes through the same way.
 */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { id, approvalId } = await ctx.params;
  return proxyToBackendStream(
    request,
    `projects/${id}/approvals/${approvalId}/record.pdf`,
  );
}
