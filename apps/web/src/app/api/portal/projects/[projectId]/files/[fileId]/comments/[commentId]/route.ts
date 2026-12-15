import { portalProxyToBackend } from "@/lib/bff/portal-proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ projectId: string; fileId: string; commentId: string }> };
/** AP-3 (FE-056): edit/delete own file comment (Portal). */
export async function PATCH(request: NextRequest, ctx: Ctx) {
  const { projectId, fileId, commentId } = await ctx.params;
  return portalProxyToBackend(request, `portal/projects/${projectId}/files/${fileId}/comments/${commentId}`);
}
export async function DELETE(request: NextRequest, ctx: Ctx) {
  const { projectId, fileId, commentId } = await ctx.params;
  return portalProxyToBackend(request, `portal/projects/${projectId}/files/${fileId}/comments/${commentId}`);
}
