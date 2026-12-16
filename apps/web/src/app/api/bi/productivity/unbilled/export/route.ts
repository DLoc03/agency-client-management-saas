import { proxyToBackendStream } from "@/lib/bff/proxy";
import { NextRequest } from "next/server";

// BI-2 (FE-066): thin BFF proxy; workload.view + Owner-only unbilled
// money are enforced on the backend route (DEC-044).
export async function GET(request: NextRequest) {
  return proxyToBackendStream(request, "bi/productivity/unbilled/export");
}
