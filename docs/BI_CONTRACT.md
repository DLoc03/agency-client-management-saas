# BI CONTRACT — Hướng 3 BI, BI-1 Profitability & Cash Flow (BE-040, DEC-044)

Status: APPROVED (DEC-044, 2026-12-16; Chủ dự án ruled all six spec questions
per the proposed defaults, plus the draft-backlog reminder). This is
the single source of truth for BI-1 metric definitions. The older
Group 8 reports (`docs/ANALYTICS_CONTRACT.md`, DEC-029) keep their own
definitions unchanged — notably their invoiced figure still includes
drafts; BI-1 separates drafts, and the UI must note the difference.

## 1. Definitions (formulas)

All figures computed at read time in tenant scope (agency from token
only, DEC-018). No pre-aggregation or cache this round. Money is
decimal strings in the agency base currency; half-up rounding per
step; delta percent is `null` when the previous period is zero;
margin is `null` when revenue is zero.

- **Project revenue (period)** = Σ `invoices.total` for the project
  with stored status `sent` or `paid`, by `issue_date` in period.
  Drafts are reported separately (`draft_total`); cancelled never
  counts. Revenue and cost run on different time axes (issue date vs
  work date), so short-period profit can be phase-shifted; the
  lifetime column is the primary figure, period is trend support.
- **Time cost** = Σ `duration_minutes / 60 × cost_rate_snapshot` over
  entries started in period (agency-local day bounds). Entries with a
  null snapshot are reported as `missing_snapshot_minutes` /
  `missing_snapshot_entries`, never silently zero.
- **Internal expenses** = Σ `converted_amount` of internal project
  expenses by `spent_on` in period.
- **Pass-through** = Σ `converted_amount` of pass-through expenses,
  reported separately and kept out of service profit; its **markup**
  Σ `converted_amount × markup_percent / 100` counts as project
  income (chủ dự án ruling 11.2).
- **Project profit** = revenue + pass-through markup − time cost −
  internal expenses. **Margin %** = profit / revenue × 100.
  This is project/client profit, NOT whole-company profit (agency
  operating costs are not in the system yet) — UI must say so.
- **Client profit** = sum of its projects (a project belongs to one
  client, no double counting), plus revenue share of agency total.
- **Issued** = Σ invoice totals (`sent` + `paid`) by `issue_date`;
  **collected** = Σ `payments.amount` by `paid_on` (cash basis).
  The two are different metrics and never substitute for each other.
  **Collection rate %** = collected / issued in the same period
  (trend indicator only; different time axes).
- **Outstanding** = Σ (`total` − payments) over stored-`sent`
  invoices at read time. **Aging** splits the overdue part by days
  past `due_date` (agency timezone): 1–30, 31–60, 61–90, over 90.
- **Draft backlog** = count + Σ total of `draft` invoices at read
  time, with oldest draft age — a reminder to process drafts, not
  revenue (chủ dự án supplement 2026-12-16).
- **Period**: `from`/`to` agency-local dates; default the last six
  calendar months including the current one, ending today. Previous
  period is the same number of days immediately before.

## 2. Currency

Consolidation axis is the agency `base_currency`. Invoices/payments
are already base-currency; expenses contribute their manually entered
`converted_amount`. History is never rewritten: a later rate change
does not change past figures. Rows containing foreign-currency
expenses carry `has_manual_conversion: true`; expense drill-down
shows original amount + currency beside the converted amount.

## 3. Permissions (inherited RBAC, no BI-specific keys)

Enforced server-side on API, aggregates, drill-down and CSV alike.

| Surface | Permission | Who holds it |
|---|---|---|
| Profitability projects/clients, data quality, time-entry + expense drill-down, their CSVs | `projects.profitability.view` | Owner only this round (chủ dự án ruling 11.3) |
| Cash flow, receivables aging, invoice + payment drill-down, their CSVs | `invoices.view` | Owner, Admin, Sales, PM, Accountant |

Portal has no BI access (staff ability only).

## 4. Endpoints (staff `/api/v1`, `{data}` envelope)

- `GET /bi/profitability/projects?from&to&client_id&status&sort=profit|margin_percent|revenue`
  — rows with period + `lifetime` figures, totals, previous-period
  totals, `delta_percent`, `draft_backlog`.
- `GET /bi/profitability/clients?from&to` — client rows + totals.
- `GET /bi/cash-flow?from&to` — zero-filled months
  `{month, issued, collected, draft}`, totals, collection rate,
  previous totals, deltas, `draft_backlog`.
- `GET /bi/receivables/aging` — outstanding, not-yet-due, four aging
  buckets with counts, `draft_backlog`.
- `GET /bi/data-quality?from&to` — snapshot coverage %, missing
  snapshot minutes/entries, unbilled billable minutes/entries/
  estimated value/missing-rate minutes, active projects missing
  estimate, projects with cost but no issued invoice, manual
  conversion expense count, `draft_backlog`.
- Drill-down (same period/filters, totals match the summary):
  `GET /bi/drill-down/invoices?kind=draft|overdue|issued&bucket&from&to&project_id&client_id`,
  `GET /bi/drill-down/payments?from&to&project_id&client_id`,
  `GET /bi/drill-down/time-entries?project_id&from&to`,
  `GET /bi/drill-down/expenses?project_id&from&to`.
- CSV (same query + permission as the screen, `locale=vi|en` headers,
  filename carries the period, currency column included):
  `GET /bi/profitability/projects/export`,
  `GET /bi/profitability/clients/export`,
  `GET /bi/cash-flow/export`, `GET /bi/receivables/aging/export`.

## 5. Settled decisions (DEC-044)

1. Drafts separated from issued revenue; draft backlog reminder with
   drill-down to process each draft.
2. Pass-through markup counts in project profit; principal excluded.
3. Profit money stays Owner-only; Accountant sees cash flow/aging.
4. Default period six months + previous-period comparison; lifetime
   project profit column included.
5. Aging buckets 1–30 / 31–60 / 61–90 / over 90 days.
6. Display name "Phân tích kinh doanh" / "Business Insights" (may
   change later).

## 6. BI-2 Productivity & Capacity (BE-041, chủ dự án rulings 2026-12-16)

All six BI-2 spec questions ruled per the proposed defaults.
Hours are exact minutes from `time_entries` started in the period
(agency-local day bounds); computed at read time, no cache.

- **Logged / billable / non-billable minutes** per person, team
  and trend bucket; **billable ratio %** = billable / logged × 100
  (`null` when logged is 0). Never abbreviated in UI copy, to stay
  distinct from the billable *rate* (money per hour).
- **Period capacity** = `weekly_capacity_minutes` × period days
  / 7, pro-rated by day — an estimate of the nominal time budget,
  not minus leave/holidays (no leave calendar exists); current
  weekly capacity applies to the whole period (no capacity
  history). **Capacity utilization %** = logged / period capacity
  × 100 (`null` on zero capacity). Project/client filters null
  both out: a filtered slice is not the whole time budget.
- **Committed week** (current Mon–Sun agency week, RC-2 formula):
  logged this week + remaining estimate on open tasks where the
  user is the accountable assignee, per task
  `max(estimate − logged on task, 0)`. Collaborators never carry
  estimate (DEC-043); their logged minutes count in their own
  figures. Status: under 80% `available`, 80–100% `busy`, over
  100% `overloaded`; zero capacity with commitment is overloaded
  with `null` utilization.
- Capacity utilization and billable ratio are different questions
  and are never merged into one score; people rows default to
  name order — no ranking, no per-person judgement colours.
- **Unbilled backlog** at read time (not period): billable entries
  with `invoice_item_id` null, by project / person / age bucket
  0–30, 31–60, over 60 calendar days (agency timezone).
  `warning_over_30_days` when any unbilled minute is older than
  30 days. Estimated value = Σ minutes/60 ×
  `billable_rate_snapshot`; missing-rate minutes reported
  separately, never invented. The value is **Owner-only**
  (`projects.profitability.view`); Admin/PM payloads and CSV omit
  the money keys entirely and see minutes only.
- **Teams** sum current members; a person in several teams counts
  in each, so team rows never sum to the agency total, which is
  returned separately over distinct people (`agency_totals`,
  `teams_overlap: true`).
- **Trend** zero-filled week (Mon–Sun) or month buckets clipped
  to the period, bucket capacity pro-rated over clipped days.
- **Period** default: last three calendar months including the
  current one, ending today; previous period same day count.
- **Data quality** (people response): missing-snapshot
  minutes/entries in period, active members without entries,
  zero-capacity members, open tasks missing estimate, entries on
  done tasks or completed/cancelled projects.

Permissions: routes carry `workload.view` (Owner/Admin/PM/Team
Member; Sales/Accountant blocked, Portal has no BI). Inside,
Owner/Admin/PM see the whole team; Team Member is pinned to their
own membership on every endpoint, drill-down and CSV whatever
filters they send.

Endpoints (staff `/api/v1`, `{data}` envelope; filters
`from&to&user_id&team_id&project_id&client_id`):

- `GET /bi/productivity/people` — rows + totals + previous totals
  + deltas + `data_quality`.
- `GET /bi/productivity/teams` — team rows + `agency_totals`.
- `GET /bi/productivity/trend?granularity=week|month` — buckets
  + totals + previous totals + deltas.
- `GET /bi/productivity/unbilled` — backlog by project/person/
  age, warning, oldest age.
- Drill-down (totals match summaries, no rate/money fields):
  `GET /bi/productivity/drill-down/time-entries?user_id&billable&unbilled&from&to&project_id&client_id&team_id`
  (unbilled without dates = all-time backlog),
  `GET /bi/productivity/drill-down/committed-tasks?user_id`.
- CSV (same query + scope, `locale=vi|en`, money columns only for
  the Owner): `people/export`, `teams/export`, `trend/export`,
  `unbilled/export` under `/bi/productivity/`.
