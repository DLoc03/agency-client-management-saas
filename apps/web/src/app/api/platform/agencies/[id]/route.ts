import { NextRequest } from "next/server";
import { platformProxyToBackend } from "@/lib/bff/platform-proxy";

type Ctx = { params: Promise<{ id: string }> };

export async function GET(request: NextRequest, { params }: Ctx) {
  const { id } = await params;
  return platformProxyToBackend(request, `platform/agencies/${id}`);
}

export async function PATCH(request: NextRequest, { params }: Ctx) {
  const { id } = await params;
  return platformProxyToBackend(request, `platform/agencies/${id}`);
}

export async function DELETE(request: NextRequest, { params }: Ctx) {
  const { id } = await params;
  return platformProxyToBackend(request, `platform/agencies/${id}`);
}
