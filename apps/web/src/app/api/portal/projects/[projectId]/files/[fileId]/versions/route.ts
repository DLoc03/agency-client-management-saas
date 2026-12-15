import { portalProxyToBackend, portalProxyToBackendStream } from "@/lib/bff/portal-proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ projectId: string; fileId: string }> };
/** AP-1 (FE-054): Portal version history + upload a new version (multipart). */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { projectId, fileId } = await ctx.params;
  return portalProxyToBackend(request, `portal/projects/${projectId}/files/${fileId}/versions`);
}
export async function POST(request: NextRequest, ctx: Ctx) {
  const { projectId, fileId } = await ctx.params;
  return portalProxyToBackendStream(request, `portal/projects/${projectId}/files/${fileId}/versions`);
}
