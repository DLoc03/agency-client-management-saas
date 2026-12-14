import { proxyToBackendStream } from "@/lib/bff/proxy";
import type { NextRequest } from "next/server";

/**
 * BFF for the identity profile picture (FE-053): multipart upload,
 * remove and binary stream of the caller's own avatar — the backend
 * pins the identity to the app token.
 */
export async function GET(request: NextRequest) {
  return proxyToBackendStream(request, "auth/avatar");
}

export async function POST(request: NextRequest) {
  return proxyToBackendStream(request, "auth/avatar");
}

export async function DELETE(request: NextRequest) {
  return proxyToBackendStream(request, "auth/avatar");
}
