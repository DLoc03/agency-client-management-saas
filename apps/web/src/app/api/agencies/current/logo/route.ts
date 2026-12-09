import { proxyToBackend } from "@/lib/bff/proxy";
import { getBackendApiUrl } from "@/lib/auth/api";
import { TOKEN_STORAGE_KEY } from "@/lib/auth/types";
import { cookies } from "next/headers";
import { NextRequest, NextResponse } from "next/server";

/**
 * BFF for the workspace branding logo (BE-021): mirrors the
 * payment-QR BFF — GET streams the image bytes, POST passes the
 * multipart upload through untouched, DELETE goes through the
 * shared JSON proxy.
 */
export async function GET(request: NextRequest) {
  const cookieStore = await cookies();
  const token = cookieStore.get(TOKEN_STORAGE_KEY)?.value;
  const url = new URL(`${getBackendApiUrl()}/v1/agencies/current/logo`);
  request.nextUrl.searchParams.forEach((v, k) => url.searchParams.append(k, v));
  const headers: Record<string, string> = {
    Accept: request.headers.get("accept") || "*/*",
  };
  if (token) headers.Authorization = `Bearer ${token}`;
  try {
    const res = await fetch(url.toString(), { method: "GET", headers });
    if (!res.ok) {
      const text = await res.text();
      return new NextResponse(text, { status: res.status, headers: { "Content-Type": res.headers.get("content-type") || "application/json" } });
    }
    const buf = await res.arrayBuffer();
    return new NextResponse(buf, {
      status: res.status,
      headers: {
        "Content-Type": res.headers.get("content-type") || "application/octet-stream",
        "Cache-Control": "private, max-age=0",
      },
    });
  } catch (err: unknown) {
    return NextResponse.json({ error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." } }, { status: 500 });
  }
}

export async function POST(request: NextRequest) {
  const cookieStore = await cookies();
  const token = cookieStore.get(TOKEN_STORAGE_KEY)?.value;
  const url = new URL(`${getBackendApiUrl()}/v1/agencies/current/logo`);
  request.nextUrl.searchParams.forEach((v, k) => url.searchParams.append(k, v));
  const headers: Record<string, string> = { Accept: request.headers.get("accept") || "application/json" };
  if (token) headers.Authorization = `Bearer ${token}`;
  const ct = request.headers.get("content-type");
  if (ct) headers["Content-Type"] = ct;
  try {
    const res = await fetch(url.toString(), { method: "POST", headers, body: request.body, duplex: "half" } as RequestInit);
    const text = await res.text();
    return new NextResponse(text, { status: res.status, headers: { "Content-Type": res.headers.get("content-type") || "application/json" } });
  } catch (err: unknown) {
    return NextResponse.json({ error: { code: "NETWORK_ERROR", message: err instanceof Error ? err.message : "Network error." } }, { status: 500 });
  }
}

export async function DELETE(request: NextRequest) {
  return proxyToBackend(request, "agencies/current/logo");
}
