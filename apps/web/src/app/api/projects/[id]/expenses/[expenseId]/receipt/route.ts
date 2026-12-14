import { proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";
type Ctx = { params: Promise<{ id: string; expenseId: string }> };
export async function GET(request: NextRequest, ctx: Ctx) {
  const { id, expenseId } = await ctx.params;
  return proxyToBackendStream(request, `projects/${id}/expenses/${expenseId}/receipt`);
}
