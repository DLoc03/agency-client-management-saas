import { proxyToBackend } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ id: string; fileId: string; commentId: string }> };
/** AP-3 (FE-056): edit/delete one file comment (staff). */
export async function PATCH(request: NextRequest, ctx: Ctx) {
  const { id, fileId, commentId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/files/${fileId}/comments/${commentId}`);
}
export async function DELETE(request: NextRequest, ctx: Ctx) {
  const { id, fileId, commentId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/files/${fileId}/comments/${commentId}`);
}
