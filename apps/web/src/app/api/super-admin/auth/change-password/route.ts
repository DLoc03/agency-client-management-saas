import { superAdminProxyToBackend } from "@/lib/bff/super-admin-proxy";
import { NextRequest } from "next/server";

export async function POST(request: NextRequest) {
  return superAdminProxyToBackend(request, "super-admin/auth/change-password");
}
