# BI CONTRACT — Hướng 3 BI, BI-1 Profitability & Cash Flow (BE-040, DEC-044)

Status: APPROVED (DEC-044, 2026-12-16; PO ruled all six spec questions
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
  income (PO ruling 11.2).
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
  revenue (PO supplement 2026-12-16).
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
| Profitability projects/clients, data quality, time-entry + expense drill-down, their CSVs | `projects.profitability.view` | Owner only this round (PO ruling 11.3) |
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
