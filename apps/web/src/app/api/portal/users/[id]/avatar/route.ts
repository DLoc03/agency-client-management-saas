import { portalProxyToBackendStream } from "@/lib/bff/portal-proxy";
import type { NextRequest } from "next/server";

/** FE-059: agency member avatar stream for Portal (same-agency pinned). */
export async function GET(
  request: NextRequest,
  { params }: { params: Promise<{ id: string }> },
) {
  const { id } = await params;
  return portalProxyToBackendStream(request, `portal/users/${id}/avatar`);
}
