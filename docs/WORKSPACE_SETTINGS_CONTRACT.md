# WORKSPACE SETTINGS CONTRACT — Phase 2, Slice 1: Workspace Settings

Status: APPROVED (DEC-034, 2026-11-30). This document is the official FE–BE contract for
the Workspace Settings slice of Phase 2. Companion documents: `docs/FINANCE_CONTRACT.md`
(payment details, sections 2 and 5.12), `docs/RBAC_AND_I18N.md`, `docs/UI_GUIDELINES.md`
(display rules), `DECISIONS.md` DEC-018 (tenancy) and DEC-034 (this contract).

## 1. Scope

The Workspace Settings surface covers exactly:

1. **General settings** — the agency's `name`, `base_currency` and `timezone`, editable
   by the agency's own staff (see D1). The `slug` is displayed read-only (D2).
2. **Payment presentation** — the existing static payment details (bank / VietQR text,
   already shipped in BE-008/FIX-031) presented in the same Settings screen, plus the
   agency's single **bank-transfer QR image** (D5, optional).
3. **Currency / timezone dropdowns** (D6) — a frontend concern; this contract only pins
   the backend validation format.

Out of scope for this slice: workspace deletion (deferred by chủ dự án decision), slug changes,
personal Profile (Phase 2 slice 2), the Portal account page (slice 2), billing and plans.

## 2. Existing foundation (verified in code — do not rebuild)

- `agencies` already carries `name`, `slug`, `base_currency`, `timezone` and the four
  payment-detail columns (`bank_name`, `bank_account_number`, `bank_account_holder`,
  `vietqr_payload`). BE-017 adds exactly one column: `payment_qr_path` (nullable).
- Payment details already have `GET`/`PATCH /agencies/{agency}/payment-details` under
  the `agencies.payment-details.update` permission (Owner + Admin). Those endpoints are
  unchanged by this slice; the Settings screen reads the same shape through §3.
- Project files (BE-011) established the private-file pattern: the `local` private disk
  (`config('portal.files.disk')`), agency-scoped directories, unguessable file names,
  authenticated streaming downloads. The QR image follows the same pattern.
- The invoice PDF (`GET /invoices/{invoice}/pdf`, dompdf) already renders the payment
  details block; this slice adds the QR image to that block when one exists.

## 3. API

All endpoints sit under `/api/v1` with `auth:sanctum` + the surface ability +
`tenant` middleware, like every business endpoint. **The agency is always the tenant
context of the token** — the routes address it as `current` and no agency id is ever
accepted from the client (DEC-018 rule 1).

| Method | Route | Permission | Behaviour |
|---|---|---|---|
| GET | `/agencies/current/settings` | any active staff membership | Full settings payload (below). |
| PATCH | `/agencies/current/settings` | `agencies.settings.manage` | Update `name`, `base_currency`, `timezone`. |
| GET | `/agencies/current/payment-qr` | any active staff membership | Stream the QR image; 404 when none. |
| POST | `/agencies/current/payment-qr` | `agencies.settings.manage` | Upload/replace the QR image (multipart, field `file`). |
| DELETE | `/agencies/current/payment-qr` | `agencies.settings.manage` | Delete the QR image (file + column). Idempotent. |
| GET | `/portal/payment-qr` | any Portal account (ability `portal`) | Stream the QR of the agency the caller's client membership belongs to; 404 when none. |

Settings payload:

```json
{
  "data": {
    "name": "Demo Agency",
    "slug": "demo-agency",
    "base_currency": "USD",
    "timezone": "Asia/Ho_Chi_Minh",
    "payment_details": {
      "id": 1,
      "bank_name": null,
      "bank_account_number": null,
      "bank_account_holder": null,
      "vietqr_payload": null
    },
    "payment_qr": { "present": false, "url": "/api/v1/agencies/current/payment-qr" }
  }
}
```

- `payment_details` is byte-identical in shape to the existing payment-details
  payload (FIX-031) so the frontend reuses one payment block.
- `payment_qr_path` (the stored path) is **never** serialized anywhere. The API
  exposes only `payment_qr.present` and the fixed stream URL.
- Upload/delete answer `{ "data": { "payment_qr": { "present": ..., "url": ... } } }`.
- PATCH answers the full settings payload.
- Errors use the shared shape: validation failures are 422 `VALIDATION_FAILED`,
  a missing QR stream is a plain 404, permission failures 403 `FORBIDDEN`.

## 4. Decisions

- **D1 — Who may edit.** A new permission `agencies.settings.manage` is held by
  `agency_owner` and `admin` (Owner implicitly holds every permission; the key is
  added to the master list and the Admin list in `config/rbac.php`). It guards the
  general-settings PATCH and the QR upload/delete. Reads (settings payload, QR
  stream) are open to any active staff membership of the agency. The existing
  payment-details endpoints keep their own permission and behaviour.
- **D2 — Slug is immutable.** Set by the Super Admin at creation time; the Settings
  payload returns it for display only and the PATCH request does not accept it.
- **D3 — Currency changes are display-only going forward.** Stored amounts are plain
  numbers without a per-record currency; changing `base_currency` never converts
  stored amounts — every screen and report simply formats with the new currency
  from then on (formatting happens at read). The frontend must warn about this in
  plain language next to the form (FE-029).
- **D4 — Timezone changes apply immediately at read.** Reminders, reports and
  "today" are computed from the agency timezone at runtime; a change takes effect
  for every subsequent computation and never recomputes history.
- **D5 — Payment QR (optional).** At most one image per agency. Rules:
  - Upload through a dropzone (UI rule §12); accepted types PNG/JPG/WebP, max 5 MB;
    anything else is a 422 `VALIDATION_FAILED`.
  - Stored on the private disk under `agency-{id}/payment-qr/` with a UUID file
    name; replacing deletes the previous file; deleting removes the file and
    nulls the column.
  - Displayed in: the Settings payment section (preview), the invoice PDF
    (embedded in the payment block when present), the internal invoice detail
    payment block, and the Portal invoice detail payment block (FE-029 and the
    Portal slice render it; the streams in §3 are the delivery mechanism).
  - Never having uploaded one renders nothing anywhere — no placeholder.
  - The image is served only through the authenticated streams (staff surface and
    Portal surface); there is no public URL. A Portal account only ever receives
    its own agency's QR.
- **D6 — Currency/timezone dropdowns are a frontend concern.** The backend keeps
  format validation only: `base_currency` must be a 3-letter uppercase code
  (`/^[A-Z]{3}$/`), `timezone` must be a valid IANA identifier (the same rule the
  Super Admin agency-creation form uses). The curated currency list (~20 common
  ISO 4217 codes, VND first) and the full IANA timezone list live in one shared
  frontend constant (FE-029), reused by the Super Admin creation form (FIX-053).

## 5. Invoice PDF

When the agency has a QR image, `InvoiceController::pdf` embeds it in the
"Payment details" block as a data URI read directly from the private disk at
render time (no HTTP round-trip), with the caption "Scan to pay by bank
transfer". The block renders when any payment detail **or** the QR is present.
Without a QR the PDF output is unchanged.

## 6. Task split

BE-017 (this contract's backend: migration, permission, endpoints, PDF, tests) →
QA-011 (adversarial review: cross-tenant access, spoofed files, permission matrix) →
FE-029 (Settings screen: general + payment + QR dropzone, shared currency/timezone
lists, Sidebar activation, EN+VI i18n) → FIX-053 (Super Admin creation form switches
currency/timezone to the shared dropdowns).
