import { NextRequest } from "next/server";
import { platformProxyToBackend } from "@/lib/bff/platform-proxy";

export async function POST(request: NextRequest) {
  return platformProxyToBackend(request, "platform/auth/change-password");
}
