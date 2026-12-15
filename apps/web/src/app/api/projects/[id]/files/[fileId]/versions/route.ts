import { proxyToBackend, proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ id: string; fileId: string }> };
/** AP-1 (FE-054): version history + upload a new version (multipart). */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { id, fileId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/files/${fileId}/versions`);
}
export async function POST(request: NextRequest, ctx: Ctx) {
  const { id, fileId } = await ctx.params;
  return proxyToBackendStream(request, `projects/${id}/files/${fileId}/versions`);
}
