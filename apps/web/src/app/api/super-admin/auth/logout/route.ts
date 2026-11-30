import { getBackendApiUrl } from "@/lib/auth/api";
import { SUPER_ADMIN_TOKEN_STORAGE_KEY } from "@/lib/super-admin/types";
import { cookies } from "next/headers";
import { NextResponse, type NextRequest } from "next/server";

export async function POST(request: NextRequest) {
  const cookieStore = await cookies();
  const token = cookieStore.get(SUPER_ADMIN_TOKEN_STORAGE_KEY)?.value;
  if (token) {
    try {
      await fetch(`${getBackendApiUrl()}/v1/super-admin/auth/logout`, {
        method: "POST",
        headers: {
          Authorization: `Bearer ${token}`,
          Accept: "application/json",
          "Accept-Language": request.headers.get("accept-language") || "en",
        },
      });
    } catch {
      // best effort
    }
  }
  cookieStore.delete(SUPER_ADMIN_TOKEN_STORAGE_KEY);
  return NextResponse.json({ data: { success: true } });
}
