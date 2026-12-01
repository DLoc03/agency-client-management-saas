import { cookies } from "next/headers";
import { NextResponse, type NextRequest } from "next/server";
import { getBackendApiUrl } from "@/lib/auth/api";
import { SUPER_ADMIN_TOKEN_STORAGE_KEY } from "@/lib/super-admin/types";
import type { ProxyOptions } from "./proxy";

/**
 * BFF proxy for the Super Admin API (/api/v1/super-admin/*).
 * Reads the super_admin_token from the httpOnly cookie and forwards
 * the request. Strictly separate from the internal app and portal
 * proxies.
 */
export async function superAdminProxyToBackend(
  request: NextRequest,
  backendPath: string,
  options?: ProxyOptions
): Promise<NextResponse> {
  const cookieStore = await cookies();
  const token = cookieStore.get(SUPER_ADMIN_TOKEN_STORAGE_KEY)?.value;

  const baseUrl = getBackendApiUrl();
  const cleaned = backendPath.replace(/^\/+/, "");
  const url = new URL(`${baseUrl}/v1/${cleaned}`);
  request.nextUrl.searchParams.forEach((value, key) => {
    url.searchParams.append(key, value);
  });

  const method = request.method;
  const headers: Record<string, string> = {
    Accept: request.headers.get("accept") || "application/json",
    "Accept-Language": request.headers.get("accept-language") || "en",
  };
  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  let body: string | undefined;
  if (!["GET", "HEAD"].includes(method)) {
    const ct = request.headers.get("content-type");
    if (ct) headers["Content-Type"] = ct;
    body = await request.text();
  }

  try {
    const res = await fetch(url.toString(), { method, headers, body });
    // FIX-064: a 401 for a request authenticated with the session
    // cookie means the Super Admin token is dead (revoked or
    // expired). Clear the httpOnly cookie, mirroring the staff
    // /api/auth/me route — while the dead cookie lingers, the
    // middleware keeps treating the visitor as authenticated and
    // bounces /super-admin/login back to /super-admin/agencies,
    // where the page waits on a session that will never arrive
    // (perpetual skeleton, no way to sign in).
    if (res.status === 401 && token) {
      cookieStore.delete(SUPER_ADMIN_TOKEN_STORAGE_KEY);
    }
    if (res.status === 204 || res.status === 205 || res.status === 304) {
      return new NextResponse(null, { status: res.status });
    }
    const text = await res.text();
    const contentType = res.headers.get("content-type") || "application/json";
    return new NextResponse(text, {
      status: res.status,
      headers: { "Content-Type": contentType },
    });
  } catch (err: unknown) {
    return NextResponse.json(
      {
        error: {
          code: "NETWORK_ERROR",
          message: err instanceof Error ? err.message : "Network error.",
        },
      },
      { status: 500 }
    );
  }
}
