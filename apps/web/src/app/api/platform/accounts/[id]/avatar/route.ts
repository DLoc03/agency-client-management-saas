import { platformProxyToBackendStream } from "@/lib/bff/platform-proxy";
import type { NextRequest } from "next/server";

/** FE-059: platform account avatar stream for the Platform Console. */
export async function GET(
  request: NextRequest,
  { params }: { params: Promise<{ id: string }> },
) {
  const { id } = await params;
  return platformProxyToBackendStream(request, `platform/accounts/${id}/avatar`);
}
