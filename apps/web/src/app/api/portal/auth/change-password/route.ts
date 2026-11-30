import { portalProxyToBackend } from "@/lib/bff/portal-proxy";
import { NextRequest } from "next/server";

/**
 * BE-018 / DEC-035 (D3): Portal change-password BFF.
 * POST → backend `POST /portal/auth/change-password`, forwarding the
 * `portal_token` httpOnly cookie like every other Portal BFF route.
 */
export async function POST(request: NextRequest) {
  return portalProxyToBackend(request, "portal/auth/change-password");
}
