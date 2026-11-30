# PROFILE CONTRACT — Phase 2, Slice 2: Personal Profile + Change Password (both surfaces)

Status: APPROVED (DEC-035, 2026-11-30). This document is the official FE–BE contract for
the Profile slice of Phase 2. Companion documents: `docs/AUTH_CONTRACT.md` (login,
memberships, tokens), `docs/RBAC_AND_I18N.md`, `docs/UI_GUIDELINES.md` (display rules),
`DECISIONS.md` DEC-018 (tenancy), DEC-031 (profile locale, BE-013) and DEC-035 (this
contract).

## 1. Scope

Every signed-in user can view and edit their own profile on both surfaces:

1. **Staff — Profile page** (`/profile`, inside the `(app)` route group): personal info
   (name; email read-only), per-workspace info (job title, phone), a change-password
   section wired to the long-existing staff endpoint, and a last-sign-in line.
2. **Portal — minimal Account page** (`/portal/account`): view name/email, edit name,
   change password (a new endpoint in this slice — until now Portal clients could only
   reset a forgotten password).

Out of scope for this slice: email change (deferred by survey decision — email is the
global login identifier and the key of the invitation/recovery flows), avatar upload
(initial avatars stay), active-session/token management, the Super Admin account page
(separate surface, already has its own change-password).

## 2. Existing foundation (verified in code — do not rebuild)

- `PATCH /auth/profile` + the Portal mirror already exist (BE-013, DEC-031) on the
  shared `UpdateProfileRequest`; until this slice they accepted exactly one field,
  `locale`. Both routes are identity-level: `ability:app` / `ability:portal` groups,
  **outside** the tenant middleware, because locale belongs to the identity.
- The staff change-password endpoint already exists: `POST /auth/change-password`
  (tenant middleware), shared `ChangePasswordRequest` (`current_password` +
  `new_password`, minimum 8 — DEC-010), wrong current password → 422
  `CURRENT_PASSWORD_MISMATCH`, success → every other token of the identity is revoked
  and the current token stays valid, response `{ changed: true }`. Until this slice no
  BFF route or UI called it, and the Portal had no equivalent at all.
- `job_title` and `phone` are columns on `memberships` (per-workspace), while `name`
  lives on the identity (`users`). Until this slice only an admin could edit them
  (`PATCH /users/{user}`), and the shared `membershipPayload` did not expose them, so
  users could not see their own values anywhere.
- `users.last_login_at` is stamped at every successful login; the payloads of the
  user's own surfaces simply never exposed it.

## 3. Decisions (DEC-035)

- **D1 — Where each field lands.** `name` writes to the **identity** (applies to every
  workspace). `job_title` + `phone` write to the **membership the caller's token is
  bound to** — and only that membership. The UI must say this in plain language ("Your
  name applies to all of your workspaces. Job title and phone belong to the current
  workspace only.").
- **D2 — Response shape.** The shared `membershipPayload` gains `job_title` + `phone`
  (purely additive — login, selection and `/me` payloads all carry them from now on).
  Both profile PATCH responses return the surface's identity payload **plus** a
  `membership` block (the bound membership's `membershipPayload`) so the FE can refresh
  session state without a second call.
- **D3 — Portal change-password mirrors staff exactly.** Same shared
  `ChangePasswordRequest`, same 422 `CURRENT_PASSWORD_MISMATCH`, same token policy
  (revoke every other token of the identity — identity-wide, across surfaces — keep the
  current one), same `{ changed: true }` response. The route sits in the
  `ability:portal` group **with** the tenant middleware, mirroring the staff route's
  placement.
- **D4 — Email is read-only.** Shown on the Profile/Account pages with a short
  explanation; no change flow in Phase 2.
- **D5 — Avatar stays initials.** The existing `Avatar` component (initial + per-user
  colour); no upload in this slice.
- **D6 — No second language control.** Language stays solely on the Topbar quick
  toggle (staff) / Portal header switcher; the Profile/Account pages do not duplicate
  it (two writers for one setting caused the FIX-049 locale race).
- **D7 — Last sign-in line.** Both `identityPayload` variants gain `last_login_at`
  (ISO string, null when never recorded). It is the moment the current session's login
  was stamped — the UI labels it as the last **sign-in**, never as "last activity".
- **D8 — Validation mirrors the directory rules.** `UpdateProfileRequest`:
  `locale` becomes `sometimes` (was `required` in BE-013 — the locale-only request
  keeps working); `name` `sometimes|string|max:255`; `job_title`
  `sometimes|nullable|string|max:255`; `phone` `sometimes|nullable|string|max:50`. An
  empty string arrives as null and clears the value. A PATCH carrying **none** of the
  four fields is a 422 `VALIDATION_FAILED`, not a silent no-op. The Portal applies
  `name`/`locale` only: the shared request validates `job_title`/`phone`, but the
  Portal controller never writes them (a client membership has no internal job title).

## 4. API

All endpoints under `/api/v1`. No new permission keys (editing your own profile needs
only a valid surface token, as in BE-013), no migrations.

| Method | Route | Middleware | Behaviour |
|---|---|---|---|
| PATCH | `/auth/profile` | `auth:sanctum` + `ability:app` | Update identity `name`/`locale`; update `job_title`/`phone` on the token's bound membership. Response: staff identity payload + `membership` block. |
| PATCH | `/portal/auth/profile` | `auth:sanctum` + `ability:portal` | Update identity `name`/`locale` only. Response: Portal identity payload + `membership` block. |
| POST | `/portal/auth/change-password` | `auth:sanctum` + `ability:portal` + `tenant` | New in this slice; staff semantics per D3. |

Selection (`select`) and invitation (`invitation`) scoped tokens keep being rejected
403 by the ability guards on all of the above, and each surface's token is rejected on
the other surface, exactly as for the BE-013 routes.

Identity payload additions (both surfaces): `last_login_at`.
Membership payload additions (shared): `job_title`, `phone`.

Errors: validation → 422 `VALIDATION_FAILED` with per-field details; wrong current
password → 422 `CURRENT_PASSWORD_MISMATCH` (localized `api.CURRENT_PASSWORD_MISMATCH`
message, as on the staff surface).

## 5. Task split

BE-018 (this contract's backend + tests) → QA-012 (adversarial review: cross-workspace
membership isolation, scoped-token rejection, Portal token revocation) → FE-030 (staff
Profile page) and FE-031 (Portal Account page) in parallel, in separate clones — the
two surfaces share no auth stack, lib or i18n namespace.
