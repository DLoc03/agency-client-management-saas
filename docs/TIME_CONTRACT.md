# TIME_CONTRACT — Resource & Time-to-Billing (Hướng 1)

Approved direction: DEC-041 (2026-12-12). Four slices RC-1 → RC-4
(BE-028/FE-047 → BE-031/FE-050), each accepted independently.
PO rulings recorded in DEC-041 govern: manual time entry first (no
timer in RC-1), cost rate Owner-only when RC-2 lands, billed time
counted in exact minutes, non-billable time attaches to a real
project with `billable = false`.

## 1. RC-1 scope (BE-028)

**In scope:** manual time entries, task estimates, own-vs-team
visibility, edit trace, billed lock marker.
**Out of scope:** timer, rates/capacity (RC-2), project expenses and
profitability (RC-3), invoice generation from time (RC-4), payroll,
leave, client-side timesheet approval, Portal visibility of hours,
agency-level operating costs.

## 2. Data model

### `tasks` addition
- `estimated_minutes` (unsigned integer, nullable) — optional
  estimate set on task create/update.

### `time_entries`
- `id`, `agency_id` (BelongsToAgency, DEC-018 fail-closed scope).
- `membership_id` — the staff membership that did the work; always
  the caller's own membership at creation (never client input).
- `project_id` (required), `task_id` (nullable; must belong to the
  same project when set).
- `started_at`, `ended_at` (both required; ended after started; one
  entry covers at most 24 hours), `duration_minutes` (computed
  server-side from the interval, exact minutes).
- `billable` (boolean, default true), `note` (nullable, max 1000).
- `source` — `manual` in RC-1; the column exists so a later timer
  slice can distinguish its rows.
- `cost_rate_snapshot`, `billable_rate_snapshot` (decimal, nullable)
  — created now, written by RC-2, **never serialized** by RC-1
  endpoints (cost rates are Owner-only).
- `invoice_item_id` (nullable FK, nullOnDelete) — the billed marker
  RC-4 sets; deleting a draft invoice releases its entries.
- Edit trace: `edited_by` (FK users, nullable), `edited_at`,
  `original_started_at`, `original_ended_at`,
  `original_duration_minutes` — the first correction pins the
  original interval; later edits keep pointing at it.
- Timestamps. No soft deletes: an unbilled entry may be deleted.

## 3. Permissions

| Permission | Owner | Admin | Sales Mgr | PM | Accountant | Team Member |
|---|---|---|---|---|---|---|
| `time.view` | ✓ (implicit) | ✓ | ✓ | ✓ | ✓ | ✓ |

Recording and correcting **own** entries needs only `time.view`.
Scope is decided in the API by role, like workload: Owner/Admin/PM
see and may correct the whole team's entries; every other staff
role sees and touches only their own (another member's entry reads
as 404, mutation answers 403 `FORBIDDEN`).

## 4. Endpoints

All under `/api/v1`, staff ability + tenant middleware,
`permission:time.view`.

- `GET /time-entries` — paginated (default 15, max 100), newest
  first. Filters: `project_id`, `task_id`, `membership_id`,
  `billable`, `from`/`to` (on `started_at`). Response carries
  `totals` (`total_minutes`, `billable_minutes`,
  `non_billable_minutes`) computed over the whole filtered set,
  inside the caller's scope.
- `POST /time-entries` — create own entry. Body: `project_id`
  (required), `task_id` (nullable), `started_at`, `ended_at`,
  `billable`, `note`. 201 with the entry.
- `GET /time-entries/{id}` — one entry, scope-guarded (404 outside
  scope or tenant).
- `PATCH /time-entries/{id}` — partial update; the interval is
  validated against stored values when only one side is sent.
  Moving to another project without naming a task clears the task
  link. Every update stamps `edited_by`/`edited_at`.
- `DELETE /time-entries/{id}` — 204.

Cross references: a project/task from another agency, or a task
from another project, answers 422 `CROSS_TENANT_REFERENCE` with
`details.field`; a nonexistent reference is a plain validation
error. A billed entry (`invoice_item_id` set) refuses update and
delete with 422 `TIME_ENTRY_BILLED_LOCKED`.

Entry payload: `id`, `membership_id`, `member {id,name,email}`,
`project {id,name}`, `task {id,title}|null`, `started_at`,
`ended_at`, `duration_minutes`, `billable`, `note`, `source`,
`billed`, `edited_by`, `edited_at`, `original_started_at`,
`original_ended_at`, `original_duration_minutes`, timestamps.
No rate or money field is ever present in RC-1.

## 5. Task estimate vs actual

Task create/update accept `estimated_minutes` (nullable, 0–100000).
Every task payload carries `estimated_minutes` and
`logged_minutes` (sum of its time entries; list/detail use a SQL
aggregate, other responses compute it on read).

## 6. Later slices (recorded, not built here)

- RC-2: membership cost/billable rates (Owner-only), snapshot into
  entries at record time, weekly capacity.
- RC-3: project expenses (pass-through/internal) + profitability.
- RC-4: draft invoice generation from billable unbilled entries and
  pass-through expenses, billed marking, release on draft delete.
