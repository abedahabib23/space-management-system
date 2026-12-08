# Phase 2 Plans: list, view, add, edit, activate / deactivate

- **Date:** 2026-12-08
- **Type:** feature
- **Performance report:** [`2026-12-08-performance-phase-2-plans.md`](2026-12-08-performance-phase-2-plans.md) (not duplicated here)

## 1. Description

**Requested:** Phase 2 of the membership roadmap: the Plans module (SRS FR-02; tickets SM-201, SM-202; decision D-04: only `max_freeze_days` is stored, the freeze rule itself is Phase 5).

**Delivered:**
- A `plans` table, model, factory and service.
- The Admin (`manage-plans` Gate) creates, edits, deactivates and reactivates plans. All staff (Admin and Employee) view the list and the detail page.
- No delete. BR-02 (price snapshot on subscriptions) is left for Phase 3; no relationships were added.
- A "Plans" menu link for all staff (desktop and responsive menus).

**Status:** Completed with warnings (non-blocking): PostgreSQL behaviour and 200 RPS capacity were not measured, and the owner-confirmable defaults in §6 are pending.

## 2. Edited files

**New:**
- `database/migrations/2026_12_08_000002_create_plans_table.php`: unique `name`, `price` decimal(10,2), `duration_days` unsigned int, nullable `features` text, `max_freeze_days` default 0, `is_active` default `true` + index (`:11-20`).
- `app/Models/Plan.php`: `$fillable` without `is_active` (`:14-20`), casts (`:22-30`), no relationships.
- `database/factories/PlanFactory.php`: default state (`:18-28`) and `inactive()` state (`:33-38`).
- `app/Services/PlanService.php`: `PER_PAGE = 30`; `paginate()` (`:16-28`), `create()` (`:33-40`), `update()` (`:45-50`), `activate()` / `deactivate()` (`:52-62`).
- `app/Http/Requests/Plan/IndexPlanRequest.php`: `status` in `active`/`inactive`, `$redirectRoute = 'plans.index'` (`:10`, `:17-22`).
- `app/Http/Requests/Plan/StorePlanRequest.php`: re-checks `manage-plans` (`:10-13`), rules (`:15-24`).
- `app/Http/Requests/Plan/UpdatePlanRequest.php`: same as Store, unique `name` ignores the current plan (`:18`).
- `app/Http/Requests/Plan/TogglePlanRequest.php`: re-checks `manage-plans` (`:9-12`).
- `app/Http/Controllers/PlanController.php`: thin controller (`index`, `create`, `store`, `show`, `edit`, `update`, `activate`, `deactivate`).
- `resources/views/plans/{index,create,edit,show}.blade.php` and `resources/views/plans/partials/fields.blade.php`.
- Tests: `tests/Feature/Plan/PlanManagementTest.php`, `tests/Feature/Plan/PlanListTest.php`, `tests/Feature/Database/PlansTableTest.php`.
- `docs/plans/2026-12-08-performance-phase-2-plans.md`: the performance report.
- `docs/plans/2026-12-08-feature-phase-2-plans.md`: this report.

**Modified:**
- `routes/web.php`: `PlanController` import (`:3`); write group `['auth', 'can:manage-plans']` (`:37-41`) registered **before** the read group `auth` (`:43-45`), so `plans/{plan}` doesn't shadow `plans/create`.
- `resources/views/layouts/navigation.blade.php`: "Plans" link for all staff, desktop (`:21-23`) and responsive (`:87-89`).
- `docs/FEATURE.md`: new C.9 Plans section and its test list; rows in B, D, E and F; route line references in C.4, C.7, C.8 and F corrected; F "Root redirect" row fixed; §I item 6 test count updated.
- `docs/ARCHITECTURE.md`: §4 tree, §6 relationships, §9 `manage-plans` enforcement, §10 migrations table.

## 3. Relevant files

- `app/Providers/AppServiceProvider.php:25`: the `manage-plans` Gate (Admin only), defined in Phase 0 and first used here.
- `bootstrap/app.php:16`: `EnsureUserIsActive` in the `web` group, so inactive staff are logged out before reaching any plan route.
- `resources/views/layouts/app.blade.php`: the app layout that shows the `success` flash.
- `app/Http/Controllers/SubscriberController.php`, `app/Services/SubscriberService.php`, `app/Http/Requests/Subscriber/*`: the Phase 1 module this one follows.
- `.claude/agents/coding-agent.md`: the coding templates.
- `docs/plan/SRS.md`, `docs/plan/ROADMAP.md`, `docs/plan/TICKETS.md`: FR-02, D-04, BR-02, SM-201, SM-202 (not edited by this task).

## 4. Calls and call workflow

All routes are in the `web` group (with `EnsureUserIsActive`) and need `auth`. `php artisan route:list --except-vendor --path=plans` lists 8 routes, with `plans/create` → `PlanController@create`:

| Method | URI | Name | Extra middleware |
|---|---|---|---|
| GET | `plans` | `plans.index` | — |
| GET | `plans/create` | `plans.create` | `can:manage-plans` |
| POST | `plans` | `plans.store` | `can:manage-plans` |
| GET | `plans/{plan}` | `plans.show` | — |
| GET | `plans/{plan}/edit` | `plans.edit` | `can:manage-plans` |
| PUT, PATCH | `plans/{plan}` | `plans.update` | `can:manage-plans` |
| PATCH | `plans/{plan}/activate` | `plans.activate` | `can:manage-plans` |
| PATCH | `plans/{plan}/deactivate` | `plans.deactivate` | `can:manage-plans` |

No `destroy` route.

**Paths:**
- **List:** `GET /plans` → `IndexPlanRequest` (invalid `status` redirects to `plans.index` with an error) → `PlanController@index` (`app/Http/Controllers/PlanController.php:18-24`) → `PlanService::paginate()` → one `count` and one `select` query → `plans.index` view.
- **Create:** `POST /plans` → `can:manage-plans` → `StorePlanRequest` → `PlanController@store` (`:31-38`) → `PlanService::create()` → redirect to `plans.index` with "Plan Created Successfully".
- **Update:** `PUT /plans/{plan}` → `can:manage-plans` → `UpdatePlanRequest` → `PlanController@update` (`:50-57`) → `PlanService::update()` → redirect to `plans.index` with "Plan Updated Successfully".
- **Activate / deactivate:** `PATCH /plans/{plan}/activate|deactivate` → `can:manage-plans` → `TogglePlanRequest` → `PlanController@activate|deactivate` (`:59-75`) → `PlanService::activate()|deactivate()` → redirect to `plans.show` with "Plan Activated Successfully" / "Plan Deactivated Successfully".
- **Show / edit:** route-model binding → the view, with no extra query in the controller (`:40-48`).

No events, jobs or transactions are involved.

```mermaid
sequenceDiagram
    actor Staff
    participant MW as web + EnsureUserIsActive + auth
    participant Gate as can:manage-plans
    participant FR as Form Request
    participant C as PlanController
    participant S as PlanService
    participant M as Plan (plans table)
    Staff->>MW: GET /plans?status=
    MW->>FR: IndexPlanRequest
    FR-->>Staff: invalid status: redirect plans.index
    FR->>C: index(validated filters)
    C->>S: paginate($filters)
    S->>M: count + select (is_active filter, order by name, id)
    C-->>Staff: view plans.index
    Staff->>MW: POST /plans, PUT /plans/{id}, PATCH /plans/{id}/activate|deactivate
    MW->>Gate: Admin only (else 403)
    Gate->>FR: Store/Update/TogglePlanRequest (re-checks Gate, rules)
    FR->>C: store / update / activate / deactivate
    C->>S: create / update / activate / deactivate
    S->>M: insert / update
    C-->>Staff: redirect plans.index or plans.show + success flash
```

## 5. Affected features

| Feature (`docs/FEATURE.md`) | Effect | Regression risk |
|---|---|---|
| Plans (C.9) | New | — (covered by the 3 test files) |
| User Accounts (C.4) | Uses `auth`, `EnsureUserIsActive` and the `manage-plans` Gate; no change to them | Low: the Gate definitions are unchanged |
| Staff Management (C.7) | Shares the navigation menu and `routes/web.php` | Low: its routes and menu link are unchanged |
| Subscribers (C.8) | Shares the navigation menu and `routes/web.php` | Low: its routes are unchanged; full suite passed |
| Shared layouts (D) | `layouts/navigation.blade.php` gained one link per menu | Low |

## 6. Implementation guide

- **Layers:** route → middleware → Form Request → thin controller → service → Eloquent model → Blade view, following the Subscribers module and the coding-agent templates.
- **Route order:** the write group (`routes/web.php:37-41`) must stay before the read group (`:43-45`); otherwise `GET plans/{plan}` matches `plans/create`.
- **Authorization:** `manage-plans` is enforced by the route `can:` middleware and re-checked in `StorePlanRequest`, `UpdatePlanRequest` and `TogglePlanRequest::authorize()`. `@can('manage-plans')` only hides the write controls: "Add plan", the Actions column and Edit links on `resources/views/plans/index.blade.php:11`, `:47`, `:63`, `:87`, and Activate / Deactivate on `resources/views/plans/show.blade.php:14`. `IndexPlanRequest` returns `true` (both roles).
- **Validation** (`app/Http/Requests/Plan/StorePlanRequest.php:15-24`, `UpdatePlanRequest.php:15-24`):
  - `name` required, string, max 255, unique (Update ignores the current plan);
  - `price` required, `numeric|decimal:0,2|min:0|max:99999999.99`;
  - `duration_days` required, integer, 1..3650;
  - `max_freeze_days` required, integer, min 0, `lte:duration_days`;
  - `features` nullable, string, max 2000.
  - All fields are required on update too (no `sometimes`), so `max_freeze_days ≤ duration_days` always holds.
- **Mass assignment:** `is_active` isn't fillable. `PlanService` sets it in `create()` (always `true`), `activate()` and `deactivate()`.
- **List:** 30 per page with `withQueryString()`, selects 6 columns, ordered by name then id, filter All / Active / Inactive (`app/Services/PlanService.php:16-28`). The index shows "No freezing" when `max_freeze_days` is 0 (`resources/views/plans/index.blade.php:79`).
- **Show:** `features` is escaped with `{{ }}` and rendered with `whitespace-pre-line` (`resources/views/plans/show.blade.php:60`).
- **Template deviation:** activate / deactivate redirect to `plans.show`, because their buttons live on the detail page (same as Subscribers).
- **Defaults awaiting owner confirmation:**
  1. plan name unique, case-sensitive exact match;
  2. list ordered by name A–Z;
  3. price may be 0 (free plan);
  4. features max 2000 characters;
  5. price shown as a plain number with 2 decimals, no thousands separator, no currency label (the currency label is an open owner question);
  6. the edit form requires all fields;
  7. `duration_days` 1..3650;
  8. `max_freeze_days` 0..`duration_days`.
- **Extending:** Phase 3 adds `scopeActive()`, refuses inactive plans for new subscriptions and snapshots the price (BR-02). Phase 5 implements the freeze rule (D-04).

## 7. Debugging guide

- **Routes:** `php artisan route:list --except-vendor --path=plans` should list 8 routes, with `plans/create` → `PlanController@create`. A 404 on `/plans/create` means the route groups were reordered.
- **Tests:**
  - `vendor/bin/phpunit --filter=PlanManagementTest` / `--filter=PlanListTest` / `--filter=PlansTableTest`;
  - `vendor/bin/phpunit tests/Feature/Plan tests/Feature/Database/PlansTableTest.php` → passed, 66 tests, 325 assertions (2026-12-08);
  - `vendor/bin/phpunit` (full suite) → passed, 209 tests, 835 assertions (2026-12-08).
- **Other checks run (2026-12-08):** `vendor/bin/pint --test` on all new and changed PHP and test files → passed; `npm run build` → built OK (CSS 64.53 kB, JS 54.34 kB).
- **Logs:** `storage/logs/laravel.log`.
- **Common errors:**
  - **403 for an Admin:** check the user's `role` and the `manage-plans` Gate in `app/Providers/AppServiceProvider.php:25`.
  - **403 for an Employee on write URLs:** expected. It costs one binding query, because route model binding runs before `can:`.
  - **Price validation errors:** `decimal:0,2` rejects more than 2 decimals and exponent notation (e.g. `1e3`).
  - **500 on a non-numeric `{plan}`** (e.g. `/plans/abc`) on PostgreSQL instead of 404: same as Subscribers; deferred (option: `whereNumber`).
  - **Tests pass but production differs:** tests run on SQLite; PostgreSQL decimal, unique and collation behaviour is not verified.

## 8. User guide

Everyone in this section must be signed in as staff.

1. **List:** click **Plans** in the top menu (`/plans`) and filter by All / Active / Inactive.
2. **View:** open a plan from the list (`/plans/{id}`). Inactive plans stay viewable.
3. **Add (Admin only):** click **Add plan** (`/plans/create`), fill in name, price, duration (days), max freeze days (0 = no freezing; can't exceed the duration) and features (one per line), then **Save**. You return to the list with "Plan Created Successfully".
4. **Edit (Admin only):** click **Edit** on the list or the plan page (`/plans/{id}/edit`) and save. You return to the list with "Plan Updated Successfully".
5. **Deactivate / activate (Admin only):** on the plan page, click **Deactivate** or **Activate** and confirm the prompt. You stay on the plan page with "Plan Deactivated Successfully" / "Plan Activated Successfully".

Employees can view the list and the detail page only; the write URLs return 403. Plans can't be deleted.

## 9. Tasks / tickets

- [x] SM-201, SM-202: plans table, model, factory, service, Form Requests, controller, views, routes and menu link.
- [x] Security review: Secure, no findings (authorization on all write routes, route order, mass assignment, money validation incl. `1e3` / negatives / overflow, XSS, CSRF, query safety).
- [x] Code review: Approve, 3 Low doc-drift findings, all fixed in correction round 1:
  - [x] (1) `docs/FEATURE.md` C.4 Gate list;
  - [x] (2) route line references in `docs/FEATURE.md`;
  - [x] (3) `docs/ARCHITECTURE.md` §6 / §9 / §10.
- [x] Tests: 3 test files, 66 tests passing; full suite 209 passing.
- [x] Local performance check (see the performance report): index 5 queries, show / edit 4, no N+1; sequential median 60–105 ms, P95 65–143 ms (indicative); 5-connection check 195 requests, 0 errors, 12.7 req/s on a single-process server; Admin `/plans` FCP/LCP 264 ms, CLS 0; no horizontal overflow at 375 px.
- [x] Owner confirmed the defaults in §6 on 2026-12-08, with two changes: plan names are unique **regardless of case**, and prices show the currency **ILS**. See `docs/plans/2026-12-08-change-plan-decisions.md`.
- [ ] Run the tests against PostgreSQL (decimal, unique, collation) once the local PostgreSQL database is set up.
- [x] Non-numeric `{plan}` (and `{subscriber}`, `{user}`) now return 404: `Route::pattern` in `routes/web.php`. See `docs/plans/2026-12-08-change-plan-decisions.md`.
- [ ] 200 RPS ramp / stress test (needs approval, a load tool and a staging environment); PostgreSQL timings, production latency and server CPU/RAM not measured.
- [ ] Performance F1 (Low): index HTML is heavy; gzip cuts it by 93%, enable compression in production.
- [ ] Performance F2 (Low, optional): `@can` is evaluated per row (~1.5 ms per render).
- [ ] Phase 3: `scopeActive()`, refuse inactive plans for new subscriptions, price snapshot (BR-02).
- [ ] Phase 5: freeze rule (D-04).
