/**
 * BFF Route Handler: POST /api/super-admin/auth/login — FE-027
 */

import { backendSuperAdminGetMe, backendSuperAdminLogin } from "@/lib/super-admin/api";
import { SUPER_ADMIN_TOKEN_STORAGE_KEY } from "@/lib/super-admin/types";
import { cookies } from "next/headers";
import { NextResponse, type NextRequest } from "next/server";

export async function POST(request: NextRequest) {
  try {
    const body = await request.json();
    const { email, password } = body || {};

    if (!email || !password) {
      return NextResponse.json(
        { error: { code: "VALIDATION_FAILED", message: "Email and password are required." } },
        { status: 422 }
      );
    }

    const locale = request.headers.get("accept-language") || "en";
    const loginResult = await backendSuperAdminLogin({ email, password }, locale);

    if (!loginResult.success) {
      return NextResponse.json({ error: loginResult.error }, { status: loginResult.status });
    }

    const { token, super_admin: initialAdmin } = loginResult.data;

    const meResult = await backendSuperAdminGetMe(token, locale);
    const admin = meResult.success ? meResult.data : initialAdmin;

    const cookieStore = await cookies();
    cookieStore.set({
      name: SUPER_ADMIN_TOKEN_STORAGE_KEY,
      value: token,
      httpOnly: true,
      secure: process.env.NODE_ENV === "production",
      sameSite: "lax",
      path: "/",
    });

    return NextResponse.json({ data: { super_admin: admin } });
  } catch (err: unknown) {
    return NextResponse.json(
      { error: { code: "SERVER_ERROR", message: err instanceof Error ? err.message : "Internal server error." } },
      { status: 500 }
    );
  }
}
