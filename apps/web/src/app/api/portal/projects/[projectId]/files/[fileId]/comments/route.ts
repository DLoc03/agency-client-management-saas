import { portalProxyToBackend } from "@/lib/bff/portal-proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ projectId: string; fileId: string }> };
/** AP-3 (FE-056): Portal comments pinned to one visible file version. */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { projectId, fileId } = await ctx.params;
  return portalProxyToBackend(request, `portal/projects/${projectId}/files/${fileId}/comments`);
}
export async function POST(request: NextRequest, ctx: Ctx) {
  const { projectId, fileId } = await ctx.params;
  return portalProxyToBackend(request, `portal/projects/${projectId}/files/${fileId}/comments`);
}
