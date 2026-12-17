import { proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";

// BI-3 (FE-068): thin BFF proxy; the approval-operations gate and the
// independent invoices.view money split are enforced in the backend
// controller (DEC-044, BI contract section 7).
export async function GET(request: NextRequest) {
  return proxyToBackendStream(request, "bi/approvals/locked-files/export");
}
