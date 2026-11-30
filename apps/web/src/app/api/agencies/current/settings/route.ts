import { proxyToBackend } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";

export async function GET(request: NextRequest) {
  return proxyToBackend(request, "agencies/current/settings");
}

export async function PATCH(request: NextRequest) {
  return proxyToBackend(request, "agencies/current/settings");
}
