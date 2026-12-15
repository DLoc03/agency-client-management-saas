import { proxyToBackendStream } from "@/lib/bff/proxy";
import type { NextRequest } from "next/server";

/** FE-059: fellow agency member avatar stream (same-agency pinned). */
export async function GET(
  request: NextRequest,
  { params }: { params: Promise<{ id: string }> },
) {
  const { id } = await params;
  return proxyToBackendStream(request, `users/${id}/avatar`);
}
