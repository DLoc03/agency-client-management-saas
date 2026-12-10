import { NextRequest } from "next/server";
import { platformProxyToBackend } from "@/lib/bff/platform-proxy";
import { PLATFORM_TOKEN_STORAGE_KEY } from "@/lib/platform/types";
import { cookies } from "next/headers";

export async function POST(request: NextRequest) {
  const res = await platformProxyToBackend(request, "platform/auth/logout");
  const cookieStore = await cookies();
  cookieStore.delete(PLATFORM_TOKEN_STORAGE_KEY);
  return res;
}
