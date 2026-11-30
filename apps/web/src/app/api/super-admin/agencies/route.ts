import { superAdminProxyToBackend } from "@/lib/bff/super-admin-proxy";
import { NextRequest } from "next/server";

export async function GET(request: NextRequest) {
  return superAdminProxyToBackend(request, "super-admin/agencies");
}

export async function POST(request: NextRequest) {
  return superAdminProxyToBackend(request, "super-admin/agencies");
}
