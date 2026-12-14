import { cookies } from "next/headers";
import { NextResponse, type NextRequest } from "next/server";
import { getBackendApiUrl } from "@/lib/auth/api";
import { INVITATION_TOKEN_STORAGE_KEY } from "@/lib/auth/types";
import { PORTAL_TOKEN_STORAGE_KEY } from "@/lib/portal-auth/types";
import type { ProxyOptions } from "./proxy";

export type PortalProxyOptions = ProxyOptions & {
  /**
   * Forward the backend response as raw bytes instead of text. Required
   * for binary bodies (e.g. the invoice PDF) — decoding them as UTF-8
   * would corrupt the file. When set, the backend's `Content-Disposition`
   * is forwarded so the browser can use the server-provided filename.
   */
  binary?: boolean;
};

/**
 * BFF proxy for the Client Portal API (/api/v1/portal/*).
 * Reads the portal_token from the httpOnly cookie (set by the portal
 * login BFF route) and forwards the request. Strictly separate from the
 * internal app proxy: the app_token is never sent to portal endpoints.
 */
export async function portalProxyToBackend(
  request: NextRequest,
  backendPath: string,
  options?: PortalProxyOptions
): Promise<NextResponse> {
  const cookieStore = await cookies();
  let token = cookieStore.get(PORTAL_TOKEN_STORAGE_KEY)?.value;
  const tokenFromSessionCookie = Boolean(token);
  if (!token && options?.invitationFallback) {
    // FIX-024: mirror of the app proxy — only the invitation
    // preview/accept routes opt in; the invitation token is valid
    // solely for those backend endpoints.
    token = cookieStore.get(INVITATION_TOKEN_STORAGE_KEY)?.value;
  }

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
    // FIX-064: a 401 for a request authenticated with the real session
    // cookie means the portal token is dead (revoked — e.g. the client
    // changed their password on another device — or expired). Clear
    // the httpOnly cookie, mirroring the staff /api/auth/me route.
    // While the dead cookie lingers, the middleware keeps treating the
    // visitor as authenticated and bounces /portal/login back to
    // /portal, trapping the UI in a blank shell (layout + null page).
    // Invitation-fallback requests are excluded: their 401 concerns
    // the invitation token, not a portal session.
    if (res.status === 401 && tokenFromSessionCookie) {
      cookieStore.delete(PORTAL_TOKEN_STORAGE_KEY);
    }
    // Null-body statuses must not carry a body (Node fetch throws otherwise).
    if (res.status === 204 || res.status === 205 || res.status === 304) {
      return new NextResponse(null, { status: res.status });
    }
    if (options?.binary) {
      // Raw bytes: never decode a PDF (or other binary) as text. Forward
      // the backend's Content-Disposition so the filename survives.
      const buffer = await res.arrayBuffer();
      const contentType =
        res.headers.get("content-type") || "application/octet-stream";
      const binaryHeaders: Record<string, string> = {
        "Content-Type": contentType,
      };
      const disposition = res.headers.get("content-disposition");
      if (disposition) binaryHeaders["Content-Disposition"] = disposition;
      return new NextResponse(buffer, {
        status: res.status,
        headers: binaryHeaders,
      });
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
 * the Portal surface (FE-052 avatar): the text-based proxy above
 * would corrupt file bytes, so request and response bodies pass
 * through as streams — mirror of proxyToBackendStream with the
 * portal_token cookie.
 */
export async function portalProxyToBackendStream(
  request: NextRequest,
  backendPath: string
): Promise<NextResponse> {
  const cookieStore = await cookies();
  const token = cookieStore.get(PORTAL_TOKEN_STORAGE_KEY)?.value;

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
      cookieStore.delete(PORTAL_TOKEN_STORAGE_KEY);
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
