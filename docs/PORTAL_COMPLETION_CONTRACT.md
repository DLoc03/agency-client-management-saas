# PORTAL COMPLETION CONTRACT — Phase 2, Slice 3: Portal functional completion

Status: APPROVED (DEC-036, 2026-12-02). This document is the official FE–BE contract
for the functional remainder of the Portal slice of Phase 2. The Portal's visual layer
(header, landing, flat project detail) already shipped in FE-032 / FE-034 / FIX-072 /
FIX-073 / FIX-074 and is not part of this contract. Companion documents:
`docs/FINANCE_CONTRACT.md` section 4.6 (Portal invoices), `docs/PORTAL_CONTRACT.md`
(Group 7), `DECISIONS.md` DEC-018 (tenancy), DEC-034 (payment QR in the PDF) and
DEC-036 (this contract).

## 1. Scope

Three functional gaps on the client Portal, all pinned to the client membership
bound to the caller's token (agency and client always come from the tenant
context, never from the request — DEC-018):

1. **Invoice PDF download** — the client can download the PDF of their own
   issued invoices.
2. **Invoice status filter** — the Portal invoice list accepts a `status`
   filter with the same semantics as the staff list.
3. **Project search on the dashboard** — FE-side only (section 4); no backend
   change.

Out of scope: in-app notifications for clients (deferred past Phase 2 by the
survey), emailing invoices to clients, any change on the staff or Super Admin
surfaces, new permission keys, migrations.

## 2. Invoice PDF download (BE-019)

- **Endpoint:** `GET /api/v1/portal/invoices/{invoiceId}/pdf`, inside the
  existing Portal route group (`auth:sanctum` + `ability:portal` + `tenant`).
  A staff (`app`) token is rejected by the group like on every Portal route.
- **Resolution:** the invoice is resolved through the Portal controller's
  existing scoped query (pinned to the membership's `client_id`). An invoice
  of another client — or of another agency — answers **404**; its existence
  is never revealed (D2).
- **Issued only (D3):** the download is served only when the invoice's
  *derived* status is `sent`, `overdue` or `paid`. A draft or cancelled
  invoice of the same client answers the same **404** as a foreign one, so
  the response never distinguishes "not yours" from "not issued".
- **Shared builder (D1):** the PDF is rendered by `App\Support\InvoicePdf`,
  the single builder also used by the staff endpoint
  `GET /api/v1/invoices/{invoice}/pdf`. Same template (`pdf.invoice`), same
  payment block, same payment-QR data URI when the agency has one (DEC-034
  D5), same `Content-Disposition` filename (`<invoice number>.pdf`). There is
  no Portal-specific template.
- **Response:** `200`, `Content-Type: application/pdf`, body starting with
  `%PDF`. The BFF forwards the binary body and `Content-Disposition`
  unchanged (FE-035).

## 3. Invoice status filter (BE-019)

- **Endpoint:** `GET /api/v1/portal/invoices?status=<value>` — the existing
  list endpoint; omitting `status` keeps the pre-slice behaviour (all of the
  client's invoices, latest first, same pagination).
- **Semantics mirror the staff index** (`docs/FINANCE_CONTRACT.md` section
  4.3), including the derived Overdue: a stored `sent` invoice past its due
  date (workspace timezone) with a balance still due.

| `status`    | Matches |
|-------------|---------|
| `overdue`   | Derived overdue only: stored `sent`, `due_date` before the workspace today, outstanding balance (same query shape as the staff index, including the payments-sum condition). |
| `unpaid`    | The client-facing grouping (D4): stored `sent` — i.e. every issued, unsettled invoice, which includes the derived-overdue ones. |
| `sent`      | Stored `sent` (therefore also the derived-overdue ones, exactly as on the staff list). |
| `paid`      | Stored `paid`. |
| `draft`     | Stored `draft`. |
| `cancelled` | Stored `cancelled`. |

- The response items keep reporting the **derived** status in their
  `status` field (PortalInvoiceResource), so an invoice found via
  `status=sent` may display as `overdue` — identical to the staff surface.
- The Portal UI (FE-035) exposes the reduced chip set **All · Unpaid ·
  Overdue · Paid** (D4); the other values remain valid API input.

## 4. Project search on the Portal dashboard (FE-035, no backend change)

- `GET /api/v1/portal/dashboard` already returns the client's **full**
  projects collection (verified in `PortalDashboardController`), so the
  search is implemented on the client: a search box above the Projects
  section filters by project name, insensitive to Vietnamese diacritics
  (the same normalisation helper as the searchable Select, FIX-068), with a
  clear empty state when nothing matches (D5). No `?search=` parameter is
  added.

## 5. Tasks

- **BE-019** — this contract's backend: shared PDF builder extraction, the
  Portal PDF route, the `status` filter, PHPUnit coverage (client pinning,
  cross-client 404, draft/cancelled 404, derived-overdue and `unpaid`
  filtering) on SQLite and MySQL 8.
- **QA-013** — independent QA review of BE-019 (blocked by BE-019).
- **FE-035** — Download PDF button on the Portal invoice detail plus a
  per-row download action on the invoice list, the filter chips of section
  3, and the dashboard project search of section 4; EN + VI i18n; real
  browser verification (blocked by QA-013).
