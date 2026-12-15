import { proxyToBackend } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ id: string; fileId: string }> };
/** AP-3 (FE-056): comments pinned to one file version (staff). */
export async function GET(request: NextRequest, ctx: Ctx) {
  const { id, fileId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/files/${fileId}/comments`);
}
export async function POST(request: NextRequest, ctx: Ctx) {
  const { id, fileId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/files/${fileId}/comments`);
}
