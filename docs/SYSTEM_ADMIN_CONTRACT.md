# SYSTEM ADMIN CONTRACT — Phase 2: System Admin (Super Admin console)

Status: APPROVED (DEC-033, 2026-11-30). This document is the official FE–BE contract for
the System Admin slice of Phase 2. Companion documents: `docs/MVP_SCOPE.md` (Super Admin
minimal scope), `docs/RBAC_AND_I18N.md`, `docs/UI_GUIDELINES.md` (display rules),
`DECISIONS.md` DEC-018 (tenancy) and DEC-033 (this contract).

## 1. Scope

The System Admin console covers exactly:

1. **Agency management** — list, detail, and creation of agencies, where creation also
   creates the agency's first Owner in the same operation.
2. **Lock / unlock an agency**, with immediate effect (see §4 D3).
3. **Four basic counters per agency** (see §4 D4).

Out of scope for this slice: billing and plans, plan limits, impersonation ("log in as"),
a dedicated audit table, self-registration of Super Admin accounts, per-agency revenue
figures (Business Analytics, Phase 3).

## 2. Existing foundation (verified in code — do not rebuild)

- The `super_admins` table and `SuperAdmin` model (name, email, password hash) exist
  since BE-003 (migration `2026_11_20_140004`), separate from the identity table:
  a Super Admin is a system account, not an identity, and holds no membership.
- `agencies.is_locked` exists; internal login into a locked agency already answers
  403 `AGENCY_LOCKED`.
- `Tenant::bypass()` (DEC-018) is the sanctioned way to run outside a tenant; every
  Super Admin operation runs inside it, behind the Super Admin guard (§4 D1).
- Nothing else exists yet: no Super Admin route, guard, or controller. This slice
  builds exactly that missing layer.

## 3. Decisions

### D1. Super Admin authentication — dedicated endpoints and guard

- `POST /super-admin/auth/login` {email, password} authenticates against the
  `super_admins` provider and issues a Sanctum token with the single ability
  `super_admin`. The internal `/auth/login` is never used for Super Admin.
  Rationale: internal tokens are bound to a membership (DEC-018); a Super Admin has
  none. A separate guard also keeps the surfaces mutually unreachable: a Super Admin
  token cannot call business APIs, and internal/Portal tokens cannot call Super Admin
  APIs (401).
- Companion endpoints: `POST /super-admin/auth/logout`,
  `GET /super-admin/auth/me`, `POST /super-admin/auth/change-password`
  ({current_password, new_password}, same shape as the internal change-password).
- FE: a dedicated `/super-admin/login` route outside the internal app layout
  (no sidebar, no agency selection).

### D2. First Super Admin account — Artisan command only

- `php artisan super-admin:create` (interactive: name, email, password) is the only
  way a Super Admin account comes into existence. There is no public registration
  endpoint and no default password in code, migrations, or seeders.

### D3. Locking an agency — blocks login and revokes tokens immediately

- `POST /super-admin/agencies/{id}/lock` and `POST /super-admin/agencies/{id}/unlock`.
- On lock: internal login **and** Portal login for that agency answer
  403 `AGENCY_LOCKED` (internal already behaves this way; Portal is extended by
  this slice), and **all live tokens of the agency's memberships are revoked** so
  the lock takes effect immediately. Unlocking does not restore old tokens; users
  sign in again.
- The agency records `locked_by` (the Super Admin's id) and `locked_at`; unlocking
  clears both. This needs one migration adding the two nullable columns to
  `agencies`. Create/lock/unlock events are written to the Laravel log; a dedicated
  audit table is out of scope.

### D4. Basic counters — four numbers per agency

- List and detail show: staff member count, client count, project count, invoice
  count, plus `created_at` and, when locked, `locked_at` / `locked_by`.
  No revenue figures in this slice.

### D5. Interface language — English first

- The Super Admin UI ships in English first; Vietnamese is added later and does not
  block acceptance (lowest i18n priority per `docs/RBAC_AND_I18N.md`). API error
  codes reuse the standard set (`INVALID_CREDENTIALS`, `AGENCY_LOCKED`, and 404 for
  an unknown agency, per the cross-tenant convention).

### D6. Agency creation — one transaction with the first Owner

- `POST /super-admin/agencies` {name, slug, base_currency, timezone,
  owner: {name, email, password}} creates the agency and its first Owner membership
  in a single transaction; any failure rolls everything back.
- `slug` is globally unique; the Owner's email is globally unique (BE-003 rule).
- No invitation email is sent for the first Owner — the account is usable
  immediately; the Super Admin hands the credentials over out of band.

## 4. Endpoints (base `/api/v1`, guard `super_admin`, inside `Tenant::bypass()`)

| Method | Path | Notes |
|---|---|---|
| POST | `/super-admin/auth/login` | public; bad credentials → 401 `INVALID_CREDENTIALS` |
| POST | `/super-admin/auth/logout` | revokes the current token |
| GET | `/super-admin/auth/me` | the Super Admin's profile |
| POST | `/super-admin/auth/change-password` | {current_password, new_password} |
| GET | `/super-admin/agencies` | paginated like other lists; 4 counters + lock state per agency |
| GET | `/super-admin/agencies/{id}` | detail + 4 counters + `locked_by` / `locked_at` |
| POST | `/super-admin/agencies` | create agency + first Owner (D6) |
| POST | `/super-admin/agencies/{id}/lock` | lock + revoke the agency's tokens (D3) |
| POST | `/super-admin/agencies/{id}/unlock` | unlock |

Safety rules: every Super Admin endpoint sits behind the dedicated guard; an
internal or Portal token is answered 401; an unknown agency id is 404.

## 5. Frontend screens

- `/super-admin/login` — email/password form on its own route, outside the app layout.
- `/super-admin/agencies` — table of agencies: name, slug, status (Active/Locked),
  the 4 counters, creation date; whole-row click opens the detail (DEC-023).
- `/super-admin/agencies/[id]` — detail with the 4 counters and a Lock/Unlock action
  styled as a danger button (light-red background, red border, strong red text,
  leading icon — UI_GUIDELINES §7/§11).
- `/super-admin/agencies/new` — creation form including the first Owner's fields;
  errors render at the point of interaction (DEC-025) and never show a raw default
  API message.

## 6. Acceptance criteria

1. The first Super Admin account is created with the Artisan command and can sign in
   at `/super-admin/login`; a Super Admin token cannot call business APIs (401) and
   an internal token cannot call Super Admin APIs (401).
2. A new agency with its first Owner is created in one operation; the Owner can sign
   in immediately with the created credentials.
3. Agency list and detail show the 4 counters matching the real data.
4. Locking an agency: its Owner/members/clients get 403 `AGENCY_LOCKED` on login and
   their previously issued tokens stop working; unlocking restores normal login.
5. There is no way to create a Super Admin account from the UI or a public API.
6. Tests: PHPUnit coverage for each error code and the cross-guard rules; any
   migration touching raw SQL is also verified on MySQL 8.
