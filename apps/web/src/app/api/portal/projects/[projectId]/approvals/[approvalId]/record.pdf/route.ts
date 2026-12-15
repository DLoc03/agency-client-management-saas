import { portalProxyToBackend } from "@/lib/bff/portal-proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ projectId: string; approvalId: string }> };
/**
 * AP-5 acceptance-record PDF, Portal twin (BE-037, DEC-042).
 * `binary` keeps the PDF bytes intact and forwards the backend's
 * localized Content-Disposition filename.
 */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { projectId, approvalId } = await ctx.params;
  return portalProxyToBackend(
    request,
    `portal/projects/${projectId}/approvals/${approvalId}/record.pdf`,
    { binary: true },
  );
}
