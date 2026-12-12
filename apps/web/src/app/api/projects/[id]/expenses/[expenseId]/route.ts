import { proxyToBackend, proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ id: string; expenseId: string }> };
// Multipart update with a replacement receipt rides POST + _method=PATCH.
export async function POST(request: NextRequest, ctx: Ctx) {
  const { id, expenseId } = await ctx.params;
  return proxyToBackendStream(request, `projects/${id}/expenses/${expenseId}`);
}
export async function PATCH(request: NextRequest, ctx: Ctx) {
  const { id, expenseId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/expenses/${expenseId}`);
}
export async function DELETE(request: NextRequest, ctx: Ctx) {
  const { id, expenseId } = await ctx.params;
  return proxyToBackend(request, `projects/${id}/expenses/${expenseId}`);
}
