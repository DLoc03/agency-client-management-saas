import { getBackendApiUrl } from "@/lib/auth/api";
import { PORTAL_TOKEN_STORAGE_KEY } from "@/lib/portal-auth/types";
import { cookies } from "next/headers";
import { NextRequest, NextResponse } from "next/server";

/**
 * BFF for the viewed agency's branding logo (BE-021): binary-
 * preserving proxy of GET /v1/portal/agency-logo, mirroring the
 * Portal payment-QR BFF — the backend pins the agency to the
 * portal token, so this only forwards bytes (or the 404 JSON).
 */
export async function GET(request: NextRequest) {
  const cookieStore = await cookies();
  const token = cookieStore.get(PORTAL_TOKEN_STORAGE_KEY)?.value;
  const url = new URL(`${getBackendApiUrl()}/v1/portal/agency-logo`);
  request.nextUrl.searchParams.forEach((v, k) => url.searchParams.append(k, v));
  const headers: Record<string, string> = { Accept: request.headers.get("accept") || "*/*" };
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
