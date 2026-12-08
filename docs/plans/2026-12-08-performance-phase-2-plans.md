## Performance Testing Report — Phase 2: Plans

### 1. Feature Information

- **Feature:** Phase 2, Plans module: list with status filter and pagination, show, create/store, edit/update, activate/deactivate.
- **Changed files:**
  - New:
    - `app/Http/Controllers/PlanController.php`
    - `app/Services/PlanService.php`
    - `app/Models/Plan.php`
    - `app/Http/Requests/Plan/*`
    - `database/migrations/2026_12_08_000002_create_plans_table.php`
    - `resources/views/plans/{index,create,edit,show}.blade.php`
    - `resources/views/plans/partials/fields.blade.php`
  - Modified: `routes/web.php` (plan route groups) and `resources/views/layouts/navigation.blade.php` (Plans link).
- **Tested routes:**
  - As Employee and Admin:
    - `GET /plans`
    - `GET /plans?status=active`
    - `GET /plans?page=5`
  - Query capture only, as Admin:
    - `?status=inactive`
    - `?page=10` (the last page)
  - `GET /plans/{id}` as Employee (and as Admin, for query capture only).
  - As Admin:
    - `GET /plans/create`
    - `GET /plans/{id}/edit`
    - `POST /plans`
    - `PATCH /plans/{id}/deactivate`
    - `PATCH /plans/{id}/activate` (to restore the plan)
  - Authorization paths as Employee:
    - `GET /plans/create` returns 403;
    - `PATCH /plans/{id}/deactivate` returns 403.
  - Reference pages (not baselines):
    - `GET /subscribers`, a list page of the same shape;
    - `GET /dashboard`, the layout only.
- **Phases run (all at local, low intensity):**
  - A.4/A.5: backend calls and queries.
  - A.2/A.3: browser.
  - B: sequential timings and one concurrency sanity check (5 connections, 15 s).
  - Not run:
    - the 200 RPS ramp, sustained and stress tests (not authorized);
    - A.6 PostgreSQL connections (no `psql`, PostgreSQL not used);
    - §4 production latency (no access).
- **Environment (local only):**
  - Windows 11, 12 logical CPUs (`nproc`). The client and the server ran on the same host.
  - PHP 8.4.27 CLI built-in server, single process, with OPcache **off** for CLI (`opcache.enable_cli=0`).
  - The server was started with `php -S 127.0.0.1:<port> vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` from `public/`. This is the exact child command that `php artisan serve` spawns (`ServeCommand::serverCommand()`).
  - **Deviation from the brief, for safety:** `artisan serve` without `--no-reload` replaces every non-passthrough env var with `false` when `.env` exists (`ServeCommand::startProcess()`). The server would then have read the `.env` database, which is the user's `database/database.sqlite`. Running the same command directly inherits the overrides unchanged.
  - Env overrides (process only; `.env` and config untouched):
    - `APP_ENV=local`, `APP_DEBUG=false`;
    - `DB_CONNECTION=sqlite`, `DB_DATABASE=<scratchpad>/perf.sqlite`;
    - `SESSION_DRIVER=database`, on the scratch SQLite file;
    - `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `LOG_CHANNEL=stderr`;
    - `VIEW_COMPILED_PATH=<scratchpad>`;
    - `BCRYPT_ROUNDS=4`, which affects only the login step and no measured route.
  - `php artisan migrate --force` ran against the scratch file only.
  - Note: Phase 1 ran with `APP_DEBUG=true`, so its absolute numbers are not directly comparable with these.
- **Test data (scratch DB):**
  - Users, from `UserFactory`: one Admin (`->admin()`) and one Employee (`->employee()`), both test accounts.
  - 300 plans from `PlanFactory`: 240 active and 60 `inactive()`.
  - 300 subscribers from `SubscriberFactory`, for the reference page.
  - 4 plans were created by the write runs. Plans 150 and 151 were deactivated and then restored.
  - The whole scratch DB was deleted afterwards.
- **Browser and tools:**
  - Browser: headless Microsoft Edge 158.0.4370.61 at 1366×768, unthrottled, driven by a Chrome DevTools Protocol script on Node 22.23.2. It used:
    - `PerformanceObserver` (LCP, CLS, long tasks);
    - Navigation and Resource Timing;
    - `Network` events;
    - `Performance.getMetrics`;
    - `HeapProfiler.collectGarbage` with `Runtime.getHeapUsage`;
    - `Emulation.setDeviceMetricsOverride` at 375 px.
  - HTTP timing: a Node `fetch` script with a session cookie and CSRF token from the login form.
  - Query capture: a scratchpad router script that wrapped the app with a temporary `DB::listen` and `Gate::after` counter. It logged SQL shape, time and gate-check counts only, never bindings.
  - In-process service and render timing: a scratchpad PHP script.
  - Re-checked as not installed: k6, JMeter, Locust, Artillery, ab, Playwright, Lighthouse, Telescope, Debugbar, psql.
- **Date:** 2026-12-08
- **Baseline:** **not available.** The feature is new, and commit `604b3fc` has no plans routes. `/subscribers` (same list shape) and `/dashboard` (same layout) are **reference pages**, not baselines. The nav link added to every page was not measured against `604b3fc`.

### 2. Browser Performance

Source: CDP in headless Edge 158, 1366×768, unthrottled, local, with the Admin test account.
- Values are the **median of 7 loads** after 1 discarded warm-up; "warm" values are the median of 5 loads. The max is shown in brackets.
- "Cold" means the cache was disabled.
- The built-in server sends **no gzip**, so transfer sizes are uncompressed.

The first browser pass measured `/plans` first, right after Edge started, and gave a cold TTFB of 247.9 ms. A second pass in reverse order gave 101.3 ms, the same as `/subscribers`. The first-pass figure is an ordering and start-up artifact, so the **second pass** is reported.

| Metric | Baseline | Current `/plans` Admin (cold) | Reference `/subscribers` (cold) | Difference vs reference | Status |
|---|---:|---:|---:|---:|---|
| TTFB | Not available | 101.3 ms [116.0]; warm 80.8 ms | 100.7 ms | +0.6 ms (+0.6 %) | Acceptable (local dev server) |
| FCP = LCP | Not available | 264 ms [268]; warm 192 ms | 244 ms | +20 ms (+8.2 %) | Acceptable |
| CLS | Not available | 0 | 0 | 0 | Good |
| TBT / long tasks | Not available | 0 ms / 0 (first pass: 2 ms / 1, before FCP) | 0 ms / 0 | 0 | Good |
| DOMContentLoaded / load | Not available | 177.2 / 209.4 ms | 218.3 / 240.7 ms | −41 / −31 ms (noise) | Acceptable |
| HTML document (transfer / decoded) | Not available | 84,017 / 83,717 B | 73,057 / 72,757 B | +10,960 B (+15.1 %) | Needs Improvement (Low), see F1 |
| JavaScript size | Not available | 1 file, 54,346 B decoded | same | 0 | Unchanged by this feature |
| CSS size | Not available | 1 file, 64,535 B decoded | same | 0 | Unchanged by this feature |
| Network requests | Not available | 10 (doc, 1 JS, 1 CSS, 6 fonts, 1 other) | 10 | 0 | Good |
| Total transfer (cold) | Not available | 321,117 B | 310,157 B | +10,960 B (+3.5 %) | Acceptable |
| Third-party requests | Not available | 0 | 0 | 0 | Good |
| DOM nodes | Not available | 483 for 30 rows (Employee: 388) | 454 | +29 (+6.4 %) | Acceptable |
| Layout / style recalc (`Performance.getMetrics`) | Not available | 2 layouts, 35.7 ms; 2 recalcs, 13.0 ms | 2 / 50.3 ms; 2 / 16.1 ms | −14.6 / −3.1 ms | Acceptable (Low confidence: per-navigation counters) |
| Browser CPU: script / total task time | Not available | 6.9 / 110.0 ms | 8.5 / 140.2 ms | −1.6 / −30.2 ms | Acceptable |
| `/plans?status=active` / `?page=5` (cold) | Not available | TTFB 86.7 / 87.8 ms; LCP 220 / 244 ms; 482 DOM nodes each | — | — | Acceptable |
| Memory-leak check (JS heap after GC) | Not available | 12 navigations (`/plans` → `?page=2` → `?status=active`), GC before each sample: 2.66, 2.87, 3.02, 3.16, 3.31, 3.45, then **flat at 3.60 MB** for the last 6 samples | — | — | Good (plateau, no growth after GC) |
| Mobile 375 px horizontal overflow (GOTCHA-001) | Not available | `document.documentElement.scrollWidth` = `clientWidth` = `body.scrollWidth` = **375**, with CLS 0, on every page tested (listed below) | `/subscribers`: 375 = 375 | 0 | Good |
| INP / event timing | Not Measured | The page has no client-side interaction beyond a GET filter form and full navigation | | | |
| Unused CSS | Not Measured | The CSS bundle is shared app-wide and not owned by this feature | | | |

Pages in the 375 px overflow check:
- Admin: `/plans`, `?page=5`, `?status=inactive`, `/plans/150`, `/plans/create`, `/plans/150/edit`.
- Employee: `/plans`, `?page=5`, `?status=inactive`, `/plans/150`.

The Edit link's `sr-only` span sits inside the `relative overflow-x-auto` wrapper, so it doesn't widen the page.

`/dashboard` (layout-only reference), cold: TTFB 64.1 ms, LCP 156 ms, document 12,662 B, 68 DOM nodes, 10 requests.

### 3. Backend and Database

All values are **local**. Query counts come from runtime `DB::listen` over HTTP, 3 requests per route (the counts were identical in all 3). Timings are **SQLite**, which is not the target engine.

**Queries per request (SQL shapes only, no bindings):**

| Route | Status | Total | SELECT / INSERT / UPDATE / DELETE | Of which feature queries | Duplicates | N+1 |
|---|---|---:|---|---:|---:|---|
| `GET /plans`, any filter or page (Employee and Admin) | 200 | 5 | 4 / 0 / 1 / 0 | 2 (count + select) | 0 | None: 30 rows render with a constant 5 queries |
| `GET /plans/{id}` (Employee and Admin), `GET /plans/{id}/edit` (Admin) | 200 | 4 | 3 / 0 / 1 / 0 | 1 (route model binding `find`) | 0 | None |
| `GET /plans/create` (Admin) | 200 | 3 | 2 / 0 / 1 / 0 | 0 | 0 | None |
| `GET /plans/create` (Employee) | 403 | 3 | 2 / 0 / 1 / 0 | 0 | 0 | None |
| `POST /plans` (Admin) | 302 | 5 | 3 / 1 / 1 / 0 | 2 (unique check + insert) | 0 | None |
| `PATCH /plans/{id}/deactivate` and `/activate` (Admin) | 302 | 5 | 3 / 0 / 2 / 0 | 2 (binding + update) | 0 | None |
| `PATCH /plans/{id}/deactivate` (Employee) | 403 | 4 | 3 / 0 / 1 / 0 | 1 (binding runs before the `can:` middleware) | 0 | None |
| `GET /subscribers` (reference) | 200 | 5 | 4 / 0 / 1 / 0 | 2 | 0 | None |
| `GET /dashboard` (reference) | 200 | 3 | 2 / 0 / 1 / 0 | 0 | 0 | None |

Feature query shapes:
- Index:
  - `select count(*) as "aggregate" from "plans" [where "is_active" = ?]`
  - `select "id", "name", "price", "duration_days", "max_freeze_days", "is_active" from "plans" [where "is_active" = ?] order by "name" asc, "id" asc limit 30 offset ?`
- Show and edit: `select * from "plans" where "id" = ? limit 1`
- Store:
  - `select count(*) as "aggregate" from "plans" where "name" = ?` (the `unique` rule)
  - `insert into "plans" (...)`
- Toggle: `update "plans" set "is_active" = ?, "updated_at" = ? where "id" = ?`

The other 3 queries on every request come from the auth and session layer that existed before this feature: session select, user select and session `UPDATE`.

| Metric | Measured Value | Confidence | Status |
|---|---:|---|---|
| Backend calls | Controller → `PlanService` exactly once per action. No service-to-service or external HTTP calls (shown by the runtime query log plus code reading) | Medium | Good |
| Database queries (index), local | 5 per request (2 from the feature), constant across `status` and `page` | High | Good |
| Duplicate queries, local | 0 on every route | High | Good |
| N+1, local | None. No query per row; the query count is independent of row count | High | Good |
| Gate checks per index render, local (`Gate::after` counter) | 32 `manage-plans` checks: 30 from the per-row `@can` plus 2 outside the loop. Plus 2 `manage-staff` checks from the navigation. No queries. 30 checks cost 1.54 ms p50 / 2.11 ms p95 in-process (n=200) | High | Low, see F2 |
| Feature query time, index unfiltered, local SQLite | count 0.20–0.34 ms; select 0.31–0.48 ms | Medium | Good |
| Feature query time, `status=active` / `inactive`, local SQLite | count 0.24–0.50 ms; select 0.36–0.80 ms | Medium | Good |
| Feature query time, `page=5` / `page=10` (offset 120 / 270), local SQLite | select 0.32–0.54 ms | Medium | Good |
| Feature query time, show `find`, local SQLite | 0.22–0.44 ms | Medium | Good |
| Feature write time, local SQLite (commit-bound on Windows) | `INSERT plans` 16.5 ms; `UPDATE plans` 13.5–14.5 ms | Medium | Acceptable |
| `PlanService::paginate()` in-process (2 queries + hydration), local SQLite, n=40 | none 2.08 / 2.57 ms; active 2.28 / 3.20; inactive 2.19 / 2.60; last page 2.00 / 2.43 (p50 / p95). Reference `SubscriberService::paginate()`: 1.96 / 2.53 | High (for SQLite) | Good |
| Query plans (SQLite `EXPLAIN QUERY PLAN`) | See the list below this table | High (for SQLite) | Good |
| Slowest query overall | Session `UPDATE` at 13.2–20.4 ms on every authenticated request (SQLite commit). Existed before this feature | Medium | Not caused by this feature |
| Blade render, in-process p50 / p95, OPcache off, n=40 | See the list below this table | High (local) | Acceptable, see F1 |
| PHP peak memory per request (`memory_get_peak_usage(true)`) | 4 MB on all routes (6 MB on the first, cold request) | Medium | Good |
| Database connections | Not Measured. SQLite has no connection server, and PostgreSQL `pg_stat_activity` was unavailable (no psql, PostgreSQL not used). By code reading, one default connection per request (Low) | Not Available | Not Measured |
| PostgreSQL query timings and plans | Not Measured: no psql, and the run used scratch SQLite by design | Not Available | Not Measured |
| Production DB latency | Production database latency: Not measured — production access unavailable. | Not Available | Not Measured |

Query plans (SQLite `EXPLAIN QUERY PLAN`):
- **Unfiltered select:** `SCAN plans USING INDEX plans_name_unique`. The ORDER BY is served by the unique index, with no sort.
- **Unfiltered count:** `SCAN … USING COVERING INDEX plans_is_active_index`.
- **Status count:** `SEARCH … USING COVERING INDEX plans_is_active_index (is_active=?)`.
- **Status select:** `SEARCH … USING INDEX plans_is_active_index (is_active=?)` plus `USE TEMP B-TREE FOR ORDER BY`.
- **Unique-name check:** `SEARCH … USING COVERING INDEX plans_name_unique (name=?)`.

Blade render, in-process p50 / p95 (OPcache off, n=40):

| View | Admin | Employee |
|---|---|---|
| `plans.index` (30 rows) | 30.1 / 33.5 ms | 36.8 / 58.9 ms (noisy) |
| `subscribers.index` (reference) | 24.7 / 31.2 ms | 28.5 / 38.7 ms |
| `dashboard` (layout only, reference) | 16.1 / 19.1 ms | 13.5 / 16.7 ms |

Other views, as Admin:
- `plans.show`: 13.5 / 17.2 ms
- `plans.edit`: 17.0 / 21.1 ms
- `plans.create`: 16.7 / 25.6 ms
- `paginator->links()`: 1.05 / 1.64 ms

### 4. Load Testing Results

**Pre-flight:**
- Target: local `http://127.0.0.1:<port>` against the isolated scratch DB.
- Reads: `GET /plans` variants (read-only). Writes: 3 POST and 3 deactivate+activate pairs only, on test data.
- Auth: test-account session cookies, plus a CSRF token for the writes.
- Load generator: Node `fetch` on the same host.
- Limits:
  - sequential runs of 20 requests per route, after 2 warm-ups;
  - concurrency of at most 5 connections for at most 15 s.
- Stop rules: any 5xx, or an error rate above 1% (from the brief), plus the §B.5 defaults.
- Server CPU/RAM monitoring wasn't available. Nobody else uses this environment.
- Data during the reads: 301 plans (300 seeded plus 1 from the query-capture POST).

**Sequential per-route timings** (client-measured total response time, after warm-up):

| Route | n | Median (TTFB) | P95 | Max | 5xx / errors |
|---|---:|---:|---:|---:|---:|
| `GET /plans` (Employee) | 20 | 77.7 ms (75.0) | 84.6 ms | 85.8 ms | 0 |
| `GET /plans?status=active` (Employee) | 20 | 88.1 ms (85.9) | 104.7 ms | 106.2 ms | 0 |
| `GET /plans?page=5` (Employee) | 20 | 95.1 ms (93.0) | 114.5 ms | 120.3 ms | 0 |
| `GET /plans` (Admin) | 20 | 96.5 ms (94.8) | 107.6 ms | 137.6 ms | 0 |
| `GET /plans?status=active` (Admin) | 20 | 105.3 ms (103.6) | 142.5 ms | 163.3 ms | 0 |
| `GET /plans?page=5` (Admin) | 20 | 81.9 ms (79.7) | 89.7 ms | 90.3 ms | 0 |
| `GET /plans/{id}` (Employee) | 20 | 62.7 ms (60.6) | 69.3 ms | 70.2 ms | 0 |
| `GET /plans/create` (Admin) | 20 | 59.6 ms (57.9) | 65.8 ms | 66.1 ms | 0 |
| `GET /plans/{id}/edit` (Admin) | 20 | 67.3 ms (65.2) | 79.1 ms | 83.3 ms | 0 |
| `GET /subscribers` (Employee, reference) | 20 | 73.6 ms (71.5) | 87.9 ms | 95.4 ms | 0 |
| `GET /subscribers` (Admin, reference) | 20 | 73.4 ms (71.5) | 85.7 ms | 94.7 ms | 0 |
| `GET /dashboard` (Admin, layout reference) | 20 | 59.8 ms (58.0) | 68.1 ms | 74.3 ms | 0 |
| `POST /plans` (Admin) → 302 | 3 | 75.3 ms | — | 78.5 ms | 0 |
| `PATCH /plans/{id}/deactivate` (Admin) → 302 | 3 | 71.6 ms | — | 72.2 ms | 0 |
| `PATCH /plans/{id}/activate` (Admin, restore) → 302 | 3 | 72.7 ms | — | 73.4 ms | 0 |

These numbers are indicative only, because the single-process server and the client share one host. With n=20, the P95 is the second-highest sample.

The index medians vary by up to 27 ms between variants with identical query plans and similar HTML, for example Admin `?page=5` at 81.9 ms against Admin unfiltered at 96.5 ms. That's host noise, not a feature effect.

Against the `/subscribers` reference:
- Admin `/plans`: median +23.1 ms (+31.5 %).
- Employee `/plans`: median +4.1 ms (+5.6 %).
- The browser cold TTFB differed by only +0.6 ms.

This is a reference comparison, not a baseline regression.

**Concurrency sanity check:** `GET /plans` rotating unfiltered, `status=active` and `page=5`, as Employee. A closed loop of 5 connections for 15.4 s.

| Requests | OK | Errors / 5xx | Throughput | Avg | P50 | P90 | P95 | P99 | Max | Stop triggered |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---|
| 195 | 195 | 0 / 0 (0 %) | 12.7 req/s | 390.0 ms | 389.4 ms | 413.3 ms | 423.0 ms | 457.5 ms | 458.5 ms | None |

The throughput is about 1 / the ~78 ms single-request service time. The latency is about 5× the sequential median because requests queue in the single-process server, which serves one request at a time. This is a **limit of the local dev server, not a measured capacity of the feature**.

| Metric | Target | Actual | Status |
|---|---:|---:|---|
| Requests per second | 200 | Not Measured at target (no approval, no load tool, no staging). Local single-process server saturated at **12.7 req/s** with 5 closed-loop connections | Not Measured |
| Average latency | — | 390.0 ms at 5 connections (queueing); sequential median 77.7–105.3 ms | Acceptable (local) |
| P95 | — | 423.0 ms at 5 connections; sequential 84.6–142.5 ms | Acceptable (local) |
| P99 | — | 457.5 ms at 5 connections | Acceptable (local) |
| Error rate | — | 0 % (0 / 195 concurrent, 0 / 249 timed sequential, 0 / 56 query-capture requests; every 403 was expected and checked) | Good |
| CPU usage | — | Not Measured: no server monitoring, and the client shared the host | Not Measured |
| RAM usage | — | Not Measured (server); PHP peak was 4 MB per request | Not Measured |
| DB connections | — | Not Measured (SQLite; no PostgreSQL access) | Not Measured |
| Ramp / sustained / recovery / stress | — | Not run: not authorized | Not Measured |

### 5. Essential Findings

There are **no Critical, High or Medium findings** in the measured areas.

**F1, Low: index page HTML weight and render cost.** Component: `resources/views/plans/index.blade.php`.
- **Evidence:**
  - The Admin document is 83,717 B for 30 rows: tbody 57,153 B, about 1,905 B per row. The Employee document is 69,920 B (about 1,475 B per row, with no Edit column).
  - 47.7 % of the Admin page is whitespace. Collapsing the indentation alone gives 47,664 B.
  - The page has 483 DOM nodes, against 454 on `/subscribers` and 68 on `/dashboard`.
  - Blade render is 30.1 ms p50, against 24.7 ms for `subscribers.index` and 16.1 ms for the layout-only `dashboard`.
  - Gzip level 6 brings the page down to **5,586 B (−93.3 %)**.
- **Impact:** about +14 ms of server render over the layout, and about +71 KB uncompressed per list view. Measurable but small: the cold LCP is still 264 ms locally. This is the same pattern as Phase 1 F1.
- **Recommendation:**
  - (a) Make sure the production web server compresses HTML (gzip or brotli). This is deployment config, not app code.
  - (b) Optional: trim the long repeated class strings in each row. Do this only if the page size grows beyond 30 rows.

**F2, Low: `@can('manage-plans')` is evaluated per row.** Component: `resources/views/plans/index.blade.php`, the Actions cell inside `@foreach`.
- **Evidence:** a `Gate::after` counter recorded 32 `manage-plans` checks per index render, 30 of them from rows. In-process, 30 `Gate::allows('manage-plans')` calls cost 1.54 ms p50 / 2.11 ms p95. That's about 5 % of the 30 ms render. No queries are involved.
- **Impact:** negligible at 30 rows. The cost is linear with page size.
- **Recommendation (optional):** evaluate the ability once before the loop, for example `@php($canManage = auth()->user()->can('manage-plans'))`, and reuse it in the header and the rows. Not required for this phase.

**Observations, not findings (no demonstrated impact, or not part of this feature):**
- **Status filter plan on SQLite:** `plans_is_active_index` plus a temp B-tree sort. That's 0.36–0.80 ms at 300 rows. A boolean index has low selectivity, and PostgreSQL may prefer a sequential scan on a small table. **Not measured on PostgreSQL**; measure there only if the plans table grows large, which is unlikely for a plans catalogue.
- **OFFSET pagination:** the last page (offset 270) took 0.32–0.54 ms. No impact at this scale.
- **Employee `PATCH …/deactivate`:** runs the route-model-binding query before the `can:` middleware returns 403. That's one extra query, which is negligible. This is the same as for Subscribers.
- **Outside this feature but on every page:**
  - an `UPDATE sessions` at 13–20 ms on SQLite, on every authenticated request (`SESSION_DRIVER=database`);
  - 6 font requests on every page load, also on `/dashboard`.
- **First-load artifact:** the first browser pass gave `/plans` a cold TTFB of 247.9 ms because it ran first after Edge started. The re-run in reverse order gave 101.3 ms. Only the re-run is reported in §2.

### 6. Measurement Confidence

| Area | Confidence | Reason |
|---|---|---|
| Browser | Medium | Real headless Edge over CDP, with 7 cold and 5 warm samples per page and a 12-sample heap series. But local, unthrottled, a dev server without gzip, and no baseline. `Performance.getMetrics` layout counters are Low |
| Backend (query counts, call path) | High | Runtime `DB::listen` capture per route, 3 requests each; the counts are deterministic and constant across filters and pages |
| Backend (timings) | Medium | 20-sample HTTP runs and 40-sample in-process runs, but OPcache is off, the client shares the host, and the variant-to-variant noise is about 25 ms |
| Database | Low | Only SQLite timings and plans. The target PostgreSQL engine, its plans and connections are Not Available |
| Load testing | Low | Local single-process `php -S`, at most 5 connections for 15 s. Not evidence of capacity |
| Production latency | Not Available | Production database latency: Not measured — production access unavailable. |

### 7. Final Assessment

- **Overall status:** no Critical, High or Medium performance issues in the measured local scope.
  - The index uses a constant 5 queries per request (2 from the feature: count plus a 6-column select). There is no N+1, no duplicates, and the ORDER BY is index-served (SQLite).
  - Show and edit use 1 feature query. Writes use 2 feature queries.
  - Every measured request had 0 errors.
  - Sequential medians were 60–105 ms on all routes.
  - Browser: CLS 0, TBT 0, the heap plateaus after GC, and there is no 375 px horizontal overflow on any Plans page (GOTCHA-001 check passed).
- **200 RPS reached:** **No / Not Measured at target.** It wasn't authorized, and there was no load tool or staging. The local single-process dev server peaked at 12.7 req/s with 5 connections, which is an environment limit.
- **Critical bottleneck:** No (in the feature code).
- **Essential optimizations:** none required for this phase.
  - F1 (Low): HTML compression in production; optionally trim the row markup.
  - F2 (Low): optionally hoist the per-row `@can` out of the loop.
- **Unmeasured areas and limitations:**
  - PostgreSQL query timings, plans and connections.
  - The 200 RPS ramp, sustained, recovery and stress tests.
  - Server CPU and RAM.
  - Production DB latency.
  - INP and unused CSS.
  - The baseline for the nav link added to every page (`604b3fc` not checked out).
  - Local numbers are not evidence of production readiness.
- **Final status:** **Partially Measured** (no Critical or High findings in the measured areas).

**Clean-up and safety:**
- Both PHP servers and headless Edge (debug port 9334) were stopped; no `msedge.exe` with the scratch profile remained.
- The scratch database, compiled views, Edge profile, logs and all temporary scripts were deleted from the session scratchpad.
- No application code, `.env`, config or tests were changed, and nothing was installed.
- The only repo write is this report. Checked against the pre-run state:
  - `git status` is unchanged (the same 38 entries);
  - the `database/database.sqlite` checksum is unchanged;
  - `storage/framework/views` still holds 76 files;
  - `storage/logs/laravel.log` is unchanged (size and mtime).
