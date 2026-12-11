import { NextRequest } from "next/server";
import { platformProxyToBackend } from "@/lib/bff/platform-proxy";

export async function GET(request: NextRequest) {
  return platformProxyToBackend(request, "platform/accounts");
}

export async function POST(request: NextRequest) {
  return platformProxyToBackend(request, "platform/accounts");
}
