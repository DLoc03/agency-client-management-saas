import { NextResponse, type NextRequest } from "next/server";
import { platformProxyToBackend } from "@/lib/bff/platform-proxy";
import { PLATFORM_TOKEN_STORAGE_KEY } from "@/lib/platform/types";
import { cookies } from "next/headers";

export async function POST(request: NextRequest) {
  const response = await platformProxyToBackend(request, "platform/auth/login");
  if (response.ok) {
    try {
      const body = await response.clone().json();
      const token = body?.data?.token as string | undefined;
      if (token) {
        const cookieStore = await cookies();
        cookieStore.set(PLATFORM_TOKEN_STORAGE_KEY, token, {
          httpOnly: true,
          sameSite: "lax",
          secure: process.env.NODE_ENV === "production",
          path: "/",
          maxAge: 60 * 60 * 8,
        });
      }
    } catch {
      // ignore
    }
  }
  return response;
}
