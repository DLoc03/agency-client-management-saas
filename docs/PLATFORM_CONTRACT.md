# PLATFORM CONTRACT — Platform Console (platform administration realm)

Status: APPROVED (DEC-040, 2026-12-10; backend foundation BE-022; SA-1 overview
BE-023; SA-2 deep agency detail + basic edit BE-024; SA-5 audit log BE-025;
SA-3 soft-delete agency BE-026; SA-4 cross-agency users + platform accounts
BE-027). This document is
the official FE–BE contract for the Platform Console surface. It **supersedes**
`docs/SYSTEM_ADMIN_CONTRACT.md` (DEC-033, Phase 2 minimal console): the surface is
renamed from "Super Admin" to **Platform Console / Quản trị nền tảng** — the name of
the workplace, not of one role — and gains RBAC inside its own realm. Companion
documents: `DECISIONS.md` DEC-018 (tenancy), DEC-033 (original console, partly
reversed by DEC-040), DEC-040 (this contract), `docs/UI_GUIDELINES.md` (display
rules).

## 1. Scope

The Platform Console is the operations realm of the platform itself. "Workspace"
inside platform administration means the permission-gated spaces a role may enter —
not an agency Workspace and not a tenant-like entity (DEC-040).

Current surface (SA-0 foundation BE-022 + FE-040, SA-1 overview BE-023,
SA-2 deep agency detail + basic edit BE-024, SA-5 audit log BE-025,
SA-3 soft-delete agency BE-026, SA-4 users + accounts BE-027):

1. **Platform authentication** — dedicated login/logout/me/change-password.
2. **Agency management** — list, deep detail (§5.2), basic edit of
   name/base_currency/timezone (§5.2), creation (with the agency's first Owner
   in the same operation), lock / unlock with immediate effect.
3. **Four basic counters per agency** — staff members, clients, projects, invoices.
4. **RBAC by role** inside the realm (see §3).
5. **System overview dashboard** — the D5 metric set plus recent / locked
   agency short lists (§5.1).
6. **Audit log** — every state-changing platform action leaves one
   append-only row with an actor snapshot (§5.3).
7. **Workspace deletion** — soft delete behind lock + typed-slug
   confirmation, Super Admin only (§5.4).
8. **Cross-agency user management** — identity lookup across agencies,
   deactivate/reactivate with immediate token revocation (§5.5).
9. **Platform account management** — create, assign role, deactivate,
   Super Admin only (§5.5).

The DEC-040 slice arc SA-0 → SA-4 is complete on the backend; SA-6
operations view remains optional.

Out of scope: billing and plans, plan limits, impersonation ("log in as"),
self-registration of platform accounts. The ticket module (Customer Service) is a
separate later round; this round only creates the role and its lookup permissions.

## 2. Foundation

- Platform accounts live in `platform_users` (renamed from `super_admins` by
  BE-022), separate from the identity table: a platform account is not an identity,
  holds no membership, and never enters a tenant context.
- The realm keeps its own guard/provider/ability (`platform`); cross-surface
  tokens are rejected with 401 in both directions (platform token on staff/Portal
  APIs, staff/Portal token on platform APIs).
- Platform operations run inside `Tenant::bypass()` with an explicit reason
  comment per call site (DEC-018); the tenant machinery is unchanged.
- Renaming is one-shot: old `/v1/super-admin` URLs answer 404 (no redirect), the
  FE cookie becomes `platform_token`, and existing sessions sign in once more.

## 3. Roles and permissions (RBAC)

Three roles in v1. Permission keys are machine codes in one consistent scheme,
`platform.<object>.<action>`, declared in `config/platform_rbac.php` (the DEC-018
pattern: API enforces, UI only hides/shows). `super_admin` implicitly holds every
permission. Every non-auth platform route declares its permission — a route
without a declaration does not belong in the realm (default-deny, test-enforced).
Missing permission answers 403 `FORBIDDEN` in the standard error shape.

| Permission | Super Admin | Platform Admin | Customer Service |
|---|:---:|:---:|:---:|
| `platform.overview.view` (SA-1) | ✓ | ✓ | ✓ |
| `platform.agencies.view` | ✓ | ✓ | ✓ (read-only) |
| `platform.agencies.create` | ✓ | ✓ | — |
| `platform.agencies.update` (SA-2) | ✓ | ✓ | — |
| `platform.agencies.lock` | ✓ | ✓ | — |
| `platform.agencies.delete` (SA-3) | ✓ | — | — |
| `platform.users.view` (SA-4) | ✓ | ✓ | ✓ (read-only) |
| `platform.users.deactivate` (SA-4) | ✓ | ✓ | — |
| `platform.audit.view` (SA-5) | ✓ | ✓ | — |
| `platform.operations.view` (SA-6) | ✓ | ✓ | — |
| `platform.accounts.manage` (SA-4) | ✓ | — | — |
| `platform.tickets.view` / `.reply` (later round) | ✓ | ✓ | ✓ |

The destructive permissions `platform.agencies.delete` and
`platform.accounts.manage` belong to Super Admin only in v1. Customer Service is
read-only lookup plus tickets; anything needing intervention is escalated.

Account lifecycle: `is_active = false` refuses login with 403 `ACCOUNT_DISABLED`
and revokes all live tokens immediately; a surviving token of a disabled account
is killed on first use. Account management (create, assign role, deactivate —
Super Admin only) landed in SA-4 (§5.5); Artisan remains the bootstrap/recovery
path (§4 D2).

## 4. Decisions carried over from DEC-033

### D1. Authentication — dedicated endpoints and guard

- `POST /platform/auth/login` {email, password} authenticates against the
  `platform_users` provider and issues a Sanctum token with the single ability
  `platform`, no agency/membership binding. Response:
  `{data: {token, platform_user: {id, name, email, role, permissions[]}}}`.
  Bad credentials → 401 `INVALID_CREDENTIALS`; disabled account → 403
  `ACCOUNT_DISABLED`.
- `GET /platform/auth/me` returns the same `platform_user` payload (role +
  effective permission codes) so the console shell renders exactly the spaces
  the account may enter. The list drives navigation only; the API enforces
  every permission per route.
- `POST /platform/auth/logout` revokes the current token (204).
  `POST /platform/auth/change-password` {current_password, new_password} keeps
  the current session and revokes every other one.

### D2. Account creation — Artisan bootstrap/recovery

- `php artisan platform:create [--role=super_admin|platform_admin|customer_service]`
  (interactive: name, email, password) is the bootstrap/recovery path. The old
  `super-admin:create` name stays as an alias (creates `super_admin` by default)
  so existing runbooks keep working. No registration endpoint, no default
  password anywhere.

### D3. Locking an agency — blocks login and revokes tokens immediately

- `POST /platform/agencies/{id}/lock` / `unlock` (permission
  `platform.agencies.lock`). On lock: staff and Portal login for that agency
  answer 403 `AGENCY_LOCKED`, and all live tokens bound to the agency are
  revoked. Unlocking does not restore old tokens. The agency records
  `locked_by` (the platform account id, plain audit reference, no FK) and
  `locked_at`; unlocking clears both. The deep detail (§5.2) resolves
  `locked_by` to the account's `{id, name, email}`; list/overview keep the
  raw account id.

### D4. Basic counters — four numbers per agency

- List and detail show staff member, client, project and invoice counts, plus
  `created_at` and, when locked, `locked_at` / `locked_by`. No revenue figures
  on this surface.
- Counting is unified across the console (DEC-040 D5): `staff_members` counts
  **active** staff memberships only — a deactivated membership never inflates
  the number — and every counter excludes soft-deleted rows. The overview
  metrics (§5.1) follow the same rule.

### D5. Agency creation — one transaction with the first Owner

- `POST /platform/agencies` (permission `platform.agencies.create`)
  {name, slug, base_currency, timezone, owner: {name, email, password}} creates
  the agency and its first Owner membership in a single transaction; any failure
  rolls everything back. `slug` and the Owner's email are globally unique
  (422 `VALIDATION_FAILED`). No invitation email; credentials are handed over
  out of band.

## 5. Endpoints (base `/api/v1`, guard `platform`, inside `Tenant::bypass()`)

| Method | Path | Permission | Notes |
|---|---|---|---|
| POST | `/platform/auth/login` | public | bad credentials → 401; disabled → 403 |
| POST | `/platform/auth/logout` | — | revokes the current token |
| GET | `/platform/auth/me` | — | profile + role + permissions[] |
| POST | `/platform/auth/change-password` | — | {current_password, new_password} |
| GET | `/platform/overview` | `platform.overview.view` | system metrics + recent/locked lists (§5.1) |
| GET | `/platform/agencies` | `platform.agencies.view` | paginated; 4 counters + lock state; soft-deleted agencies stay listed flagged `is_deleted`/`deleted_at`, sorted last (FIX-091), detail/mutations still 404 |
| GET | `/platform/agencies/{id}` | `platform.agencies.view` | deep detail (§5.2) |
| PATCH | `/platform/agencies/{id}` | `platform.agencies.update` | edit name/base_currency/timezone (§5.2) |
| POST | `/platform/agencies` | `platform.agencies.create` | create agency + first Owner (D5) |
| POST | `/platform/agencies/{id}/lock` | `platform.agencies.lock` | lock + revoke agency tokens (D3) |
| POST | `/platform/agencies/{id}/unlock` | `platform.agencies.lock` | unlock |
| DELETE | `/platform/agencies/{id}` | `platform.agencies.delete` | soft-delete, locked + slug confirmation (§5.4) |
| GET | `/platform/audit-logs` | `platform.audit.view` | paginated, newest first (§5.3) |
| GET | `/platform/users` | `platform.users.view` | search identities across agencies (§5.5) |
| GET | `/platform/users/{id}` | `platform.users.view` | identity + memberships (§5.5) |
| POST | `/platform/users/{id}/deactivate` | `platform.users.deactivate` | disable identity, revoke tokens (§5.5) |
| POST | `/platform/users/{id}/reactivate` | `platform.users.deactivate` | re-enable identity (§5.5) |
| GET | `/platform/accounts` | `platform.accounts.manage` | platform accounts (§5.5) |
| POST | `/platform/accounts` | `platform.accounts.manage` | create account (§5.5) |
| PATCH | `/platform/accounts/{id}` | `platform.accounts.manage` | edit name/role (§5.5) |
| POST | `/platform/accounts/{id}/deactivate` | `platform.accounts.manage` | disable account, revoke tokens (§5.5) |
| POST | `/platform/accounts/{id}/reactivate` | `platform.accounts.manage` | re-enable account (§5.5) |

Safety rules: every platform endpoint sits behind the dedicated guard; a staff or
Portal token is answered 401; a missing permission is 403 `FORBIDDEN`; an unknown
agency id is 404 `NOT_FOUND`.

### 5.1 System overview (SA-1, BE-023, DEC-040 D5)

`GET /platform/overview` (permission `platform.overview.view`, held by all three
roles) returns one read-only snapshot:

```json
{
  "data": {
    "metrics": {
      "agencies_total": 12,
      "agencies_locked": 1,
      "users_total": 40,
      "staff_memberships_active": 25,
      "client_memberships_active": 9,
      "projects_total": 30,
      "invoices_total": 55,
      "agencies_created_last_30_days": 3
    },
    "recent_agencies": [ { "id": 12, "name": "...", "slug": "...",
      "base_currency": "VND", "timezone": "Asia/Ho_Chi_Minh",
      "is_locked": false, "locked_at": null, "locked_by": null,
      "created_at": "2026-12-10T00:00:00.000000Z",
      "counters": { "staff_members": 1, "clients": 0, "projects": 0, "invoices": 0 } } ],
    "locked_agencies": [ ]
  }
}
```

Metric semantics:

- `agencies_total` / `agencies_locked` — live agencies (soft-deleted excluded);
  locked = `is_locked` currently true.
- `users_total` — every identity row, with or without memberships.
- `staff_memberships_active` / `client_memberships_active` — memberships of
  that kind with `is_active = true` only; deactivated memberships are not
  working seats and are never counted (DEC-040 D5).
- `projects_total` / `invoices_total` — live rows across all agencies,
  soft-deleted excluded. No system-wide revenue figure: agencies carry
  different base currencies and revenue analytics belongs to Phase 3 BI.
- `agencies_created_last_30_days` — agencies whose `created_at` falls within
  the last 30 days at request time.
- `recent_agencies` — newest agencies first, at most 5, each in the agency
  resource shape above (four counters included, D4).
- `locked_agencies` — currently locked agencies, most recently locked first
  (`locked_at` descending), at most 5, same resource shape.

### 5.2 Deep agency detail + basic edit (SA-2, BE-024, DEC-040 D6)

`GET /platform/agencies/{id}` (permission `platform.agencies.view`, held by
all three roles) returns the base agency resource (identity, lock state, four
counters — D4) extended with the operations summary:

```json
{
  "data": {
    "id": 12, "name": "...", "slug": "...", "base_currency": "VND",
    "timezone": "Asia/Ho_Chi_Minh", "is_locked": true,
    "locked_at": "2026-12-10T00:00:00.000000Z",
    "locked_by": { "id": 3, "name": "Lena Locker", "email": "lena@platform.test" },
    "created_at": "2026-12-01T00:00:00.000000Z",
    "counters": { "staff_members": 2, "clients": 1, "projects": 6, "invoices": 6 },
    "owner": { "user_id": 7, "membership_id": 9, "name": "...",
      "email": "owner@acme.test", "is_active": true },
    "staff_members": [
      { "membership_id": 9, "user_id": 7, "name": "...", "email": "owner@acme.test",
        "roles": ["agency_owner"], "is_active": true,
        "last_login_at": "2026-12-10T01:00:00.000000Z" }
    ],
    "client_memberships": [
      { "membership_id": 11, "user_id": 8, "name": "...", "email": "clara@client.test",
        "client": { "id": 4, "name": "Demo Client Co" }, "is_active": true,
        "last_login_at": null }
    ],
    "recent_projects": [
      { "id": 21, "name": "...", "status": "in_progress",
        "client": { "id": 4, "name": "Demo Client Co" },
        "start_date": "2026-12-01", "due_date": null,
        "created_at": "2026-12-09T00:00:00.000000Z" }
    ],
    "recent_invoices": [
      { "id": 31, "number": "INV-2026-0006", "status": "sent", "total": "600.00",
        "currency": "VND", "client": { "id": 4, "name": "Demo Client Co" },
        "issue_date": "2026-12-09", "due_date": "2026-12-23", "paid_at": null,
        "created_at": "2026-12-09T00:00:00.000000Z" }
    ],
    "brand": { "brand_color": "#0E7C66", "has_logo": true },
    "payment": { "details_configured": true, "qr_configured": true }
  }
}
```

Detail semantics:

- `locked_by` is the resolved platform account `{id, name, email}`, or `null`
  while unlocked; when the account no longer exists (no FK) name/email are
  `null` and the id is still shown. List/overview keep the raw account id.
- `owner` is the current Owner (staff membership holding `agency_owner`), or
  `null` when none exists. `staff_members` lists every staff membership —
  deactivated seats included with `is_active: false` — Owner first, then
  active seats, then by name; `roles` are machine keys. `client_memberships`
  lists Portal memberships with the client each belongs to. Soft-deleted
  memberships never appear.
- `recent_projects` / `recent_invoices` are the five newest live rows
  (`created_at` descending) with safe display fields only (name/status/dates,
  invoice number/total) — the console administers the platform, it does not
  read tenant business content. Invoice `currency` is the agency
  `base_currency`.
- `brand` is view-only status (DEC-040 D6): the configured `brand_color`
  (or `null`) and whether a logo is configured; `logo_path` is never
  serialized. `payment` is configured-or-not status only — the bank account
  number and `payment_qr_path` never cross this surface.
- Unknown or soft-deleted agency id → 404 `NOT_FOUND`.

`PATCH /platform/agencies/{id}` (permission `platform.agencies.update` —
Super Admin + Platform Admin; Customer Service gets 403 `FORBIDDEN`) edits the
basic information. Any subset of the three fields may be sent:

- `name` — string, max 255.
- `base_currency` — 3-letter uppercase ISO code, validated exactly like
  Workspace Settings.
- `timezone` — an IANA timezone identifier, validated exactly like
  Workspace Settings.

The slug is immutable: sending a `slug` different from the current one is
refused with 422 `VALIDATION_FAILED` (field `slug`, localized message) and
nothing is applied; resubmitting the current slug is accepted. Brand colour
and logo are not editable from the console in this slice (unknown fields are
ignored). Success answers 200 with the deep detail shape above. Unknown or
soft-deleted agency id → 404 `NOT_FOUND`; validation failures use the
standard error shape with localized field messages.

### 5.3 Audit log (SA-5, BE-025, DEC-040)

Every state-changing action inside the platform realm writes exactly one
append-only row to `platform_audit_logs`, through the single write point
`App\Support\PlatformAudit` (the Notifier pattern), inside the same DB
transaction as the action itself. This partly reverses DEC-033, which had
excluded a dedicated audit table from the minimal console; the existing
`Log::info` lines stay in place alongside the table. Platform sign-in is
**not** audited in this slice — the survey scoped SA-5 to administrative
actions, and a login event can be added later under its own action key.

Recorded actions in this slice (SA-3/SA-4 add theirs to the same class):

| Action key | When | Metadata |
|---|---|---|
| `agency.created` | agency + first Owner created (D5) | `name`, `base_currency`, `timezone`, `owner_email` |
| `agency.updated` | basic edit PATCH succeeds (§5.2) | `changes`: per changed field `{from, to}`; resubmitted identical values are not changes |
| `agency.locked` | agency locked (D3) | — |
| `agency.unlocked` | agency unlocked (D3) | — |
| `agency.deleted` | agency soft-deleted (§5.4) | `name` |
| `user.deactivated` | identity deactivated (§5.5) | `name` |
| `user.reactivated` | identity reactivated (§5.5) | `name` |
| `account.created` | platform account created (§5.5) | `name`, `role` |
| `account.updated` | platform account edited (§5.5) | `changes`: per changed field `{from, to}` |
| `account.deactivated` | platform account deactivated (§5.5) | `name`, `role` |
| `account.reactivated` | platform account reactivated (§5.5) | `name`, `role` |

Actor and target are **snapshots without foreign keys** (DEC-040 E7): the row
stores the platform account's id, name, email and role at action time, plus
the target type (`agency`, `user` or `account`), id and a human-readable
label (the agency slug, or the person's/account's email),
so the trace survives the account or the target being deleted. Metadata is
scrubbed recursively at the write point — any key naming a password, token
or secret is dropped — so credentials can never reach the log. The request
IP is stored when available. Rows are never updated or deleted through the
API; a failed action (validation, rolled-back creation) writes no row.

`GET /platform/audit-logs` (permission `platform.audit.view` — Super Admin +
Platform Admin; Customer Service gets 403 `FORBIDDEN`) lists rows newest
first with the standard pagination envelope (`per_page` default 15, max 100).
Optional filters: `action` (exact key), `target_type`, `target_id`.

```json
{
  "data": [
    {
      "id": 42,
      "actor": { "id": 3, "name": "Paula Platform",
        "email": "paula@platform.test", "role": "platform_admin" },
      "action": "agency.updated",
      "target": { "type": "agency", "id": 12, "label": "audited-co" },
      "metadata": { "changes": { "name": { "from": "Old Name", "to": "New Name" } } },
      "ip_address": "127.0.0.1",
      "created_at": "2026-12-11T02:00:00.000000Z"
    }
  ],
  "meta": { "total": 1, "per_page": 15, "current_page": 1, "last_page": 1 }
}
```

`action` and `actor.role` are machine keys; the FE translates them (DEC-040
keeps EN = VI parity from the start).

### 5.4 Soft-delete agency (SA-3, BE-026, DEC-040 D3)

`DELETE /platform/agencies/{id}` behind `platform.agencies.delete` — Super
Admin only; Platform Admin and Customer Service get 403 `FORBIDDEN`, staff /
Portal tokens 401. Deletion is **soft** (`deleted_at`; the `Agency` model
already carried `SoftDeletes`, so this slice adds no migration): child data
stays in the database, hard delete is out of scope, and there is no restore
through the UI in this slice (recovery, if ever needed, is a database
operation under its own decision).

Two preconditions guard the action, both answered 422 in the standard error
shape with nothing deleted:

1. The agency must already be **locked** — otherwise
   `AGENCY_DELETE_REQUIRES_LOCK`. The lock has already revoked every agency
   token, so nobody is inside the workspace when it disappears; the delete
   also re-deletes agency tokens defensively inside the same transaction.
2. The request body must repeat the agency **slug exactly**
   (`{ "slug": "doomed-co" }`) — the console asks the operator to type it.
   A wrong or missing slug answers `AGENCY_DELETE_SLUG_MISMATCH` with
   `details.field = "slug"`.

Success answers `200 { "data": { "deleted": true, "id": … } }` and writes one
`agency.deleted` audit row (§5.3) in the same transaction. An unknown or
already soft-deleted agency answers 404 `NOT_FOUND`, so deleting twice is
safe to retry. Afterwards the agency is absent from the list, detail (404)
and overview; its members' memberships are no longer offered at login (an
identity whose only membership was in the deleted workspace gets
403 `NO_ACTIVE_MEMBERSHIP`), select/switch into it and any surviving bound
token are refused as `AGENCY_LOCKED`, and pending invitations into it no
longer open the invitation-only login path.

The **slug stays taken**: the unique index and the creation validation both
count soft-deleted rows, so recreating an agency with the same slug is
refused with 422. Freeing a deleted slug would need its own decision.

### 5.5 Cross-agency users + platform accounts (SA-4, BE-027, DEC-040 D4 + D7)

**Users** (DEC-040 D4 level b — lookup plus identity-level
deactivate/reactivate, never a password reset for somebody else):

`GET /platform/users` (permission `platform.users.view`, all three roles —
Customer Service lookup is read-only) searches identities across every
agency: `?search=` matches name or email by fragment, `?email=` matches the
exact email; standard pagination (`per_page` default 15, max 100), ordered
by name. Each row carries `id`, `name`, `email`, `locale`, `is_active`,
`last_login_at`, `created_at`, `memberships_count` and
`active_memberships_count`. No password, hash or token ever crosses this
surface.

`GET /platform/users/{id}` (same permission) adds `memberships`: every
membership of the identity across agencies — `membership_id`, `kind`
(`staff`/`client`), the `agency` (`id`, `name`, `slug`, `is_locked`,
`is_deleted` — a soft-deleted agency still shows, flagged), the attached
`client` for Portal memberships, staff `roles` as machine keys,
`is_active`, and the membership's own `deactivated_at`/`deactivated_by`.
Unknown id → 404 `NOT_FOUND`.

`POST /platform/users/{id}/deactivate` and `/reactivate` (permission
`platform.users.deactivate` — Super Admin + Platform Admin; Customer
Service gets 403 `FORBIDDEN`) operate on the **identity**, so they affect
every agency the person belongs to; deactivating one membership stays the
agency Owner/Admin's job inside Workspace. Deactivation sets
`users.is_active = false` and deletes **every** token of the identity
(staff, Portal, selection, invitation) in the same transaction: live
sessions die immediately, login answers 403 `ACCOUNT_DISABLED`, and a
token that somehow survives is refused and dropped by `ResolveTenant` and
by the select/switch flow. Memberships are untouched, so reactivation
restores access as it was — but old tokens are never restored, the person
signs in again. Repeating deactivation (or reactivation) on an identity
already in that state is a no-op: 200 with the current detail, no second
audit row. Each real transition writes one `user.deactivated` /
`user.reactivated` audit row (§5.3) in the same transaction and answers
200 with the detail shape above. No migration: `users.is_active` already
existed — this slice wires the endpoint and the live-session kill that
were missing.

**Accounts** (DEC-040 D7 flipped — the console manages its own accounts;
Artisan `platform:create` remains bootstrap/recovery, §4 D2). Every
endpoint sits behind `platform.accounts.manage`, Super Admin only;
Platform Admin and Customer Service get 403 `FORBIDDEN`, staff/Portal
tokens 401.

- `GET /platform/accounts` — paginated list (`?search=` name/email
  fragment), each row `id`, `name`, `email`, `role`, `is_active`,
  `is_current` (the caller's own account), timestamps.
- `POST /platform/accounts` {name, email, password, role} — validated
  exactly like `platform:create`: unique email (duplicate → 422
  `VALIDATION_FAILED`), password at least 8 characters, role one of the
  three realm roles. Answers 201 with the account shape.
- `PATCH /platform/accounts/{id}` — any subset of `name` and `role`.
  The email is the account's identity and does not change here; the
  password is never set for somebody else in this slice (holders change
  their own; Artisan is the recovery path). Resubmitting identical values
  is a no-op with no audit row.
- `POST /platform/accounts/{id}/deactivate` + `/reactivate` — the BE-022
  mechanism: `is_active = false` refuses login (`ACCOUNT_DISABLED`) and
  revokes every live token immediately; reactivation restores login, not
  old tokens. Repeat calls are no-ops as above.

Two safety rails, both 422 in the standard error shape with nothing
applied: an account cannot deactivate **itself**
(`CANNOT_DEACTIVATE_SELF`), and the **last active Super Admin** can
neither be deactivated nor demoted (`PLATFORM_LAST_SUPER_ADMIN`) — the
console must never lock itself out of its own administration. Demoting an
already-inactive Super Admin is allowed (it holds no active seat). Every
real transition writes one audit row (`account.created` /
`account.updated` with per-field `{from, to}` changes /
`account.deactivated` / `account.reactivated`) in the same transaction;
the password never reaches the log. Unknown account id → 404 `NOT_FOUND`.

## 6. Frontend (FE-040)

- Route `/[locale]/platform/**`, BFF `app/api/platform/**`, cookie
  `platform_token`, lib `lib/platform/`, i18n namespace `Platform` (keys moved
  as-is, EN = VI parity kept). Header title "Platform Console" / "Quản trị nền
  tảng"; dark-red favicon `#991B1B` unchanged (UI_GUIDELINES §18).
- Sidebar shell in the Workspace design language (§17) with the realm's dark-red
  identity; navigation items appear per the session's `permissions[]` — a space
  the role may not enter is not shown. The account page shows the account's role.

## 7. Acceptance criteria (SA-0)

1. Existing platform account signs in at the renamed surface with role
   `super_admin` after migration; password unchanged; one re-login.
2. Cross-surface isolation holds both ways (401); old `/v1/super-admin` URLs 404.
3. `customer_service` can list/view agencies but gets 403 on create/lock/unlock;
   `platform_admin` can lock/unlock and holds neither destructive permission;
   `me` returns role + permissions per role.
4. A deactivated account cannot log in (403 `ACCOUNT_DISABLED`) and its live
   token dies immediately.
5. Tests: PHPUnit full suite green, including the default-deny route audit;
   the rename migration is verified on MySQL 8 before merge.
