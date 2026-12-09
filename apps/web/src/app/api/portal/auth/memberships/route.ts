/**
 * BFF Route Handler: GET /api/portal/auth/memberships — FE-038
 * Proxies Laravel GET /api/v1/auth/memberships using the portal token
 * from the httpOnly cookie. Only active client memberships are exposed
 * to the Portal (the staff BFF route of the same name keeps `staff`).
 * The Portal header's agency switcher renders only when this returns
 * two or more memberships.
 */

import { backendPortalGetMemberships } from "@/lib/portal-auth/api";
import { PORTAL_TOKEN_STORAGE_KEY } from "@/lib/portal-auth/types";
import { cookies } from "next/headers";
import { NextResponse, type NextRequest } from "next/server";

export async function GET(request: NextRequest) {
  try {
    const cookieStore = await cookies();
    const token = cookieStore.get(PORTAL_TOKEN_STORAGE_KEY)?.value;

    if (!token) {
      return NextResponse.json(
        { error: { code: "UNAUTHENTICATED", message: "Unauthenticated." } },
        { status: 401 }
      );
    }

    const locale = request.headers.get("accept-language") || "en";
    const result = await backendPortalGetMemberships(token, locale);

    if (!result.success) {
      if (result.status === 401) {
        cookieStore.delete(PORTAL_TOKEN_STORAGE_KEY);
      }
      return NextResponse.json(
        { error: result.error },
        { status: result.status }
      );
    }

    return NextResponse.json({
      data: result.data.filter((membership) => membership.kind === "client"),
    });
  } catch (err: unknown) {
    return NextResponse.json(
      {
        error: {
          code: "SERVER_ERROR",
          message: err instanceof Error ? err.message : "Internal server error.",
        },
      },
      { status: 500 }
    );
  }
}
