import { proxyToBackend } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";

type Ctx = { params: Promise<{ membershipId: string }> };

export async function PATCH(request: NextRequest, ctx: Ctx) {
  const { membershipId } = await ctx.params;
  return proxyToBackend(request, `time/rates/${membershipId}`);
}
