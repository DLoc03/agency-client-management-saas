import { superAdminProxyToBackend } from "@/lib/bff/super-admin-proxy";
import { NextRequest } from "next/server";

export async function GET(request: NextRequest, { params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  return superAdminProxyToBackend(request, `super-admin/agencies/${id}`);
}
