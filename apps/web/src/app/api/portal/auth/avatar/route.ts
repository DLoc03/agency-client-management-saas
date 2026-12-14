import { portalProxyToBackendStream } from "@/lib/bff/portal-proxy";
import type { NextRequest } from "next/server";

/**
 * BFF for the identity profile picture (FE-052): multipart upload,
 * remove and binary stream of the caller's own avatar — the backend
 * pins the identity to the portal token.
 */
export async function GET(request: NextRequest) {
  return portalProxyToBackendStream(request, "portal/auth/avatar");
}

export async function POST(request: NextRequest) {
  return portalProxyToBackendStream(request, "portal/auth/avatar");
}

export async function DELETE(request: NextRequest) {
  return portalProxyToBackendStream(request, "portal/auth/avatar");
}
