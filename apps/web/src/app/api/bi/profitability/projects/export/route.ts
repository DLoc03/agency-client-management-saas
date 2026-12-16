import { proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";

// BI-1 (FE-065): thin BFF proxy; permission lives on the backend route
// (profit money Owner-only, cash flow/aging invoices.view — DEC-044).
export async function GET(request: NextRequest) {
  return proxyToBackendStream(request, "bi/profitability/projects/export");
}
