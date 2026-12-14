import { platformProxyToBackendStream } from "@/lib/bff/platform-proxy";
import type { NextRequest } from "next/server";

/**
 * BFF for the platform account profile picture (FE-053): multipart
 * upload, remove and binary stream of the caller's own avatar.
 */
export async function GET(request: NextRequest) {
  return platformProxyToBackendStream(request, "platform/auth/avatar");
}

export async function POST(request: NextRequest) {
  return platformProxyToBackendStream(request, "platform/auth/avatar");
}

export async function DELETE(request: NextRequest) {
  return platformProxyToBackendStream(request, "platform/auth/avatar");
}
