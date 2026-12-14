import { cookies } from "next/headers";
import { NextResponse, type NextRequest } from "next/server";
import { getBackendApiUrl } from "@/lib/auth/api";
import { PLATFORM_TOKEN_STORAGE_KEY } from "@/lib/platform/types";
import type { ProxyOptions } from "./proxy";

/**
 * BFF proxy for the Platform Console API (/api/v1/platform/*).
 * Reads the platform_token from the httpOnly cookie and forwards
 * the request. Strictly separate from the internal app and portal
 * proxies.
 */
export async function platformProxyToBackend(
  request: NextRequest,
  backendPath: string,
  _options?: ProxyOptions
): Promise<NextResponse> {
  const cookieStore = await cookies();
  const token = cookieStore.get(PLATFORM_TOKEN_STORAGE_KEY)?.value;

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
    // cookie means the Platform token is dead (revoked or expired).
    // Clear the httpOnly cookie so the middleware lets the login page
    // render instead of bouncing back to a protected route.
    if (res.status === 401 && token) {
      cookieStore.delete(PLATFORM_TOKEN_STORAGE_KEY);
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

/**
 * Streaming variant for multipart uploads and binary downloads on
 * the Platform surface (FE-053 avatar) — mirror of the Portal
 * stream proxy with the platform_token cookie.
 */
export async function platformProxyToBackendStream(
  request: NextRequest,
  backendPath: string
): Promise<NextResponse> {
  const cookieStore = await cookies();
  const token = cookieStore.get(PLATFORM_TOKEN_STORAGE_KEY)?.value;

  const baseUrl = getBackendApiUrl();
  const cleaned = backendPath.replace(/^\/+/, "");
  const url = new URL(`${baseUrl}/v1/${cleaned}`);
  request.nextUrl.searchParams.forEach((value, key) => {
    url.searchParams.append(key, value);
  });

  const headers: Record<string, string> = {
    Accept: request.headers.get("accept") || "application/json",
    "Accept-Language": request.headers.get("accept-language") || "en",
  };
  if (token) headers.Authorization = `Bearer ${token}`;
  const ct = request.headers.get("content-type");
  if (ct) headers["Content-Type"] = ct;

  const hasBody = !["GET", "HEAD"].includes(request.method);
  try {
    const res = await fetch(url.toString(), {
      method: request.method,
      headers,
      body: hasBody ? request.body : undefined,
      duplex: "half",
    } as RequestInit);
    if (res.status === 401 && token) {
      cookieStore.delete(PLATFORM_TOKEN_STORAGE_KEY);
    }
    if (res.status === 204 || res.status === 205 || res.status === 304) {
      return new NextResponse(null, { status: res.status });
    }
    const outHeaders: Record<string, string> = {
      "Content-Type": res.headers.get("content-type") || "application/json",
      "Cache-Control": "private, max-age=0",
    };
    const disposition = res.headers.get("content-disposition");
    if (disposition) outHeaders["Content-Disposition"] = disposition;
    return new NextResponse(res.body, { status: res.status, headers: outHeaders });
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
