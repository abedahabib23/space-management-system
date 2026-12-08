## Performance Testing Report — Phase 1: Subscribers

### 1. Feature Information

- **Feature:** Phase 1, Subscribers module (list/search/filter/paginate, show, create, edit, update, activate/deactivate).
- **Changed files:**
  - `app/Http/Controllers/SubscriberController.php`
  - `app/Http/Requests/Subscriber/{Index,Store,Update,Toggle}SubscriberRequest.php`
  - `app/Models/Subscriber.php`
  - `app/Services/SubscriberService.php`
  - `database/factories/SubscriberFactory.php`
  - `database/migrations/2026_12_08_000001_create_subscribers_table.php`
  - `resources/views/subscribers/{index,create,edit,show}.blade.php`
  - Modified: `routes/web.php`, `resources/views/layouts/navigation.blade.php`
- **Tested routes:**
  - `GET /subscribers`, measured with no filter, `?search=ahmad`, `?search=0791 234`, `?status=active`, `?page=2` and the last page `?page=167`
  - `GET /subscribers/{id}`, `GET /subscribers/create`, `GET /subscribers/{id}/edit`
  - `POST /subscribers`, `PUT /subscribers/{id}`
  - `PATCH /subscribers/{id}/deactivate` and `/activate` (as Admin)
  - `GET /dashboard`, used only as a same-layout reference page
- **Phases run (major feature, so all phases at local intensity):**
  - A.4/A.5 backend calls and queries
  - A.2/A.3 browser
  - B baseline plus a short ramp to the authorized 10 RPS cap
  - Not run: B 200 RPS, sustained and stress tests (not authorized), A.6 PostgreSQL connections and §4 production latency (no access).
- **Environment (local only):**
  - Machine: Windows 11, Intel i5-10500H (12 logical CPUs), 15.8 GB RAM.
  - PHP: PHP 8.4.27 CLI built-in server (`php -S`, single process, the same server `php artisan serve` uses). OPcache is **off** for CLI (`opcache.enable_cli=0`). `APP_DEBUG=true` (from `.env`, not overridden).
  - Isolation: the app ran against an **isolated scratch SQLite file** through env overrides only (`DB_CONNECTION=sqlite`, `DB_DATABASE=<scratchpad>`, `VIEW_COMPILED_PATH=<scratchpad>`, `LOG_CHANNEL=stderr`). Sessions and cache (database drivers) also lived in that scratch DB.
  - Untouched: `.env`, the user's `database/database.sqlite` (checksum unchanged) and the local PostgreSQL setup.
  - The client and the server shared the same machine.
- **Test data:**
  - 5,000 subscribers from `SubscriberFactory` (4,000 active, 1,000 inactive), including 30 named "Ahmad Test n" and 20 with phones `0791234xxx`.
  - Test accounts: one Admin and one Employee, created in the scratch DB with `UserFactory`.
  - 4 extra subscribers were created by the POST runs. The whole scratch DB was deleted afterwards.
- **Browser and tools:**
  - Headless Microsoft Edge 158.0.4370.61 through a Chrome DevTools Protocol script (Node 22.23.2): `PerformanceObserver`, Navigation and Resource Timing, `Performance.getMetrics`, `Network` events, `HeapProfiler.collectGarbage` and `Runtime.getHeapUsage`.
  - HTTP timing: a Node 22 `fetch` script. Query capture: a temporary `DB::listen` in a scratchpad router script that wrapped `public/index.php`; it logged SQL shape and time only, never bindings. In-process render/service timing: a scratchpad PHP script.
  - Not installed: k6, JMeter, Locust, Artillery, ab, Playwright, Lighthouse, Telescope, Debugbar, psql.
- **Date:** 2026-12-08
- **Baseline:** **not available.** The feature is new; commit `604b3fc` has no subscribers routes. The nav link added to every page was not measured against `604b3fc`, because that would have meant checking out the old commit in the user's working tree. `/dashboard` is shown only as a **same-layout reference**, not a baseline.

### 2. Browser Performance

Source: CDP in headless Edge 158 at 1366×768, unthrottled, local. Values are the **median of 7 loads** after 1 discarded warm-up. "Cold" means the cache was disabled. The built-in server sends **no gzip**, so transfer sizes are uncompressed.

| Metric | Baseline | Current `/subscribers` (cold) | Reference `/dashboard` (cold) | Difference vs reference | Status |
|---|---:|---:|---:|---:|---|
| TTFB | Not available | 166.1 ms (max 288.2); warm 107.1 ms | 81.6 ms | +84.5 ms | Acceptable (local dev server) |
| FCP | Not available | 404 ms (warm 248 ms) | 172 ms | +232 ms | Acceptable |
| LCP | Not available | 404 ms (max 572); warm 248 ms | 172 ms | +232 ms | Acceptable |
| CLS | Not available | 0 | 0 | 0 | Good |
| TBT / long tasks | Not available | 0 ms / 1 long task (before FCP) | 0 ms / 0 | — | Good |
| DOMContentLoaded / load | Not available | 284 / 331 ms | 179 / 180 ms | +105 / +151 ms | Acceptable |
| HTML document (transfer / decoded) | Not available | 88,684 / 88,384 B | 15,063 / 14,763 B | +73.6 KB | Needs Improvement (Low): see F1 |
| JavaScript size | Not available | 1 file, 54,346 B decoded | same | 0 | Unchanged by this feature |
| CSS size | Not available | 1 file, 58,532 B decoded | same | 0 | Unchanged by this feature |
| Network requests | Not available | 11 (doc, 1 JS, 1 CSS, 6 fonts, other) | 10 | +1 | Good |
| Total transfer (cold) | Not available | 319,781 B | 246,160 B | +73.6 KB (the document) | Acceptable |
| Third-party requests | Not available | 0 | 0 | 0 | Good |
| DOM nodes | Not available | 487 (30 rows) | 67 | +420 | Acceptable |
| Layout / style recalc (`Performance.getMetrics`) | Not available | 2 layouts, 50.3 ms; 2 recalcs, 23.2 ms | 2 / 12.2 ms; 3 / 6.4 ms | +38 ms layout | Acceptable |
| Browser CPU: script / total task time | Not available | 24.3 / 181.6 ms | 24.0 / 86.4 ms | +95 ms task | Acceptable |
| Browser memory (JS heap after GC) | Not available | 1.58 MB | 2.47 MB | — | Good |
| Memory-leak check | Not available | 12 navigations (index, then page 2, then search), GC before each sample: 2.90, 3.35, 3.56, then flat at **3.54 MB** for the last 9 samples | — | — | Good (no growth after GC) |
| `?search=ahmad` (cold) | Not available | TTFB 115.5 ms, LCP 284 ms, document 80,361 B, 475 DOM nodes | — | — | Acceptable |
| INP / event timing | Not Measured | The page has no client-side interaction beyond form submit and full navigation (Alpine is only used for the nav dropdown) | | | |
| Unused CSS | Not Measured | Not collected; the CSS bundle is shared app-wide and this feature doesn't own it | | | |

### 3. Backend and Database

Query counts come from runtime `DB::listen` capture over HTTP (all values local). Timings are **SQLite**, which is not the target engine.

**Queries per request (SQL shapes are in the evidence section; no bindings are recorded):**

| Route | Total | SELECT / INSERT / UPDATE / DELETE | Of which feature queries | Duplicates | N+1 |
|---|---:|---|---:|---:|---|
| `GET /subscribers` (any filter or page) | 5 | 4 / 0 / 1 / 0 | 2 (count + select) | 0 | None: 30 rows render with a constant 5 queries |
| `GET /subscribers/{id}` and `/{id}/edit` | 4 | 3 / 0 / 1 / 0 | 1 (route model binding) | 0 | None |
| `GET /subscribers/create` | 3 | 2 / 0 / 1 / 0 | 0 | 0 | None |
| `POST /subscribers` | 6 | 4 / 1 / 1 / 0 | 3 (2 unique checks + insert) | 0 | None |
| `PUT /subscribers/{id}` | 7 | 5 / 0 / 2 / 0 | 4 (binding + 2 unique checks + update) | 0 | None |
| `PATCH /subscribers/{id}/deactivate` as Admin (302) | 5 | 3 / 0 / 2 / 0 | 2 (binding + update) | 0 | None |
| `PATCH .../deactivate` as Employee (403) | 4 | 3 / 0 / 1 / 0 | 1 (binding runs before the `can:` middleware) | 0 | None |

The other queries on every request come from the auth and session layer that existed before this feature: session select, user select and session update (`SESSION_DRIVER=database`).

| Metric | Measured Value | Confidence | Status |
|---|---:|---|---|
| Backend calls | Controller → `SubscriberService` exactly once per action. No service-to-service or external HTTP calls (shown by the runtime query log plus code reading) | Medium | Good |
| Database queries (index) | 5 per request (2 feature) — local | High | Good |
| Duplicate queries | 0 on every route — local | High | Good |
| N+1 | None. The query count is constant regardless of row count — local | High | Good |
| Feature query time, unfiltered index (single sample) — local SQLite | count 0.64 ms, select 0.49 ms | Medium | Good |
| Feature query time, `search=ahmad` — local SQLite | count 7.95 ms, select 0.77 ms | Medium | Acceptable (see F2) |
| Feature query time, `search=0791 234` — local SQLite | count 7.84 ms, select 5.54 ms | Medium | Acceptable (see F2) |
| Feature query time, `status=active` / `page=2` / last page (offset 4980) — local SQLite | 0.81+0.37 / 0.48+0.40 / 0.34+1.11 ms | Medium | Good |
| `SubscriberService::paginate()` in-process (2 queries + hydration), p50 / p95 over 35 runs — local SQLite | none 2.68 / 3.37 ms; ahmad 5.80 / 8.29 ms; phone 10.91 / 14.82 ms; active 3.14 / 4.55 ms | High (for SQLite) | Good / Acceptable |
| Query plans (SQLite `EXPLAIN QUERY PLAN`) | `LIKE '%…%'` count and select: `SCAN subscribers`. Status filter: `SEARCH … USING (COVERING) INDEX subscribers_is_active_index`. Deep OFFSET: `SCAN subscribers` | High (for SQLite) | As expected (known) |
| Slowest query overall | session `UPDATE` at 13.5–19.2 ms on every authenticated request (SQLite commit on Windows). This existed before the feature | Medium | Not caused by this feature |
| Slowest feature query | 15.6–15.9 ms for the `INSERT`/`UPDATE subscribers` write commits; the slowest read was 7.95 ms (search count) | Medium | Acceptable |
| Blade render, `subscribers.index` (30 rows), in-process p50 / p95, OPcache off | 31.6 / 38.9 ms (layout-only `dashboard` view: 13.1 ms; `subscribers.show`: 15.2 ms; `paginator->links()`: 1.3 ms) | High (local) | Acceptable (see F1) |
| PHP peak memory per request (`memory_get_peak_usage(true)`) | 4 MB on all routes — local | Medium | Good |
| Database connections | Not Measured. SQLite has no connection server; PostgreSQL `pg_stat_activity` was unavailable (no psql, local PG not set up). By code reading: one default connection per request (Low confidence) | Not Available | Not Measured |
| PostgreSQL query timings / plans | Not Measured: no psql and the local PostgreSQL isn't set up | Not Available | Not Measured |
| Production DB latency | Production database latency: Not measured — production access unavailable. | Not Available | Not Measured |

### 4. Load Testing Results

**Pre-flight:**
- Target: local `http://127.0.0.1:8765` (isolated scratch DB). Endpoint: `GET /subscribers`, rotating unfiltered, `search=ahmad`, `status=active` and `page=2`. Read-only.
- Auth: one Employee test-account session cookie.
- Load generator: Node `fetch`, open loop with a fixed arrival rate, on the same machine.
- Each stage lasted 15 s with a 3 s pause between stages.
- Stop thresholds: §B.5 defaults.
- Server CPU/RAM monitoring wasn't available. Nobody else uses this environment.

**Sequential per-route timings** (30 samples per GET, 3 per write, paced at ≤10 RPS, after warm-up; client-measured total response time):

| Route | n | Median | P95 | Max | Errors |
|---|---:|---:|---:|---:|---:|
| `GET /subscribers` | 30 | 77.9 ms (TTFB 75.9) | 102.0 ms | 104.9 ms | 0 % |
| `GET /subscribers?search=ahmad` | 30 | 87.4 ms | 115.3 ms | 175.8 ms | 0 % |
| `GET /subscribers?search=0791 234` | 30 | 107.6 ms | 185.0 ms | 202.3 ms | 0 % |
| `GET /subscribers?status=active` | 30 | 95.7 ms | 191.1 ms | 222.5 ms | 0 % |
| `GET /subscribers?page=2` | 30 | 75.6 ms | 148.6 ms | 373.7 ms | 0 % |
| `GET /subscribers?page=167` (last) | 30 | 73.4 ms | 119.1 ms | 142.4 ms | 0 % |
| `GET /subscribers/{id}` | 30 | 65.9 ms | 77.3 ms | 83.2 ms | 0 % |
| `GET /subscribers/create` | 30 | 66.9 ms | 91.6 ms | 104.2 ms | 0 % |
| `GET /subscribers/{id}/edit` | 30 | 65.1 ms | 78.4 ms | 88.3 ms | 0 % |
| `GET /dashboard` (reference) | 30 | 56.7 ms | 118.2 ms | 119.2 ms | 0 % |
| `POST /subscribers` (302) | 3 | 85.7 ms | 85.9 ms | 85.9 ms | 0 % |
| `PUT /subscribers/{id}` (302) | 3 | 79.3 ms | 79.5 ms | 79.5 ms | 0 % |
| `PATCH …/deactivate`, Admin (302) | 3 | 89.8 ms | 104.1 ms | 104.1 ms | 0 % |
| `PATCH …/activate`, Admin (302, restore) | 3 | 92.2 ms | 142.4 ms | 142.4 ms | 0 % |

The P95 values come from only 30 samples (3 for the writes), so treat them as indicative. Index versus the reference page: median +21.2 ms (+37.4 %). This is a reference comparison, not a baseline regression.

**Open-loop arrival rate, `GET /subscribers` mix:**

| Stage | Sent | Achieved RPS | Errors | Avg | P50 | P90 | P95 | P99 | Max | Max in-flight |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 5 RPS × 15 s | 75 | 5.0 | 0 (0 %) | 126.9 ms | 124.6 ms | 149.1 ms | 178.8 ms | 212.0 ms | 212.0 ms | 2 |
| 10 RPS × 15 s | 150 | **6.9** | 0 (0 %) | 1,631 ms | 756 ms | 5,232 ms | **6,417 ms** | 6,857 ms | 6,942 ms | **29** |

**Stop condition reached at 10 RPS** (P95 more than 10× the 5 RPS stage and growing, as the queue built up), so the load was not increased. The generator wasn't the bottleneck: all 150 requests went out within 14.9 s. The single-process PHP built-in server (OPcache off, service time about 100–145 ms) queued the requests. This is a **limit of the local dev server, not a measured limit of the feature**.

| Metric | Target | Actual | Status |
|---|---:|---:|---|
| Requests per second | 200 | Max sustainable locally: **5 RPS** (10 offered saturated at 6.9). The 200 RPS ramp was not authorized | Not Measured at target (local dev-server bound) |
| Average latency | — | 126.9 ms at 5 RPS | Acceptable (local) |
| P95 | — | 178.8 ms at 5 RPS; 6,417 ms at 10 RPS offered | Acceptable at 5; saturated at 10 (environment) |
| P99 | — | 212.0 ms at 5 RPS | Acceptable (local) |
| Error rate | — | 0 % (0 / 225 load requests; 0 / 312 sequential requests) | Good |
| CPU usage | — | Not Measured: no server monitoring, and the client ran on the same host | Not Measured |
| RAM usage | — | Not Measured (server); PHP peak was 4 MB per request | Not Measured |
| DB connections | — | Not Measured: SQLite, no PostgreSQL access | Not Measured |
| Sustained / recovery / stress | — | Not run: not authorized, and the stop condition was reached at 10 RPS | Not Measured |

### 5. Essential Findings

There are **no Critical or High findings** in the measured areas. The only significant latency growth came from the single-process local dev server, not from the feature's code.

**F1, Low: index page HTML weight and render cost.** Component: `resources/views/subscribers/index.blade.php`.
- **Evidence:**
  - The document is 88,384 B for 30 rows, against 14,763 B for the same layout on `/dashboard`.
  - Each table row is about 1,804 B, about 52.9 KB across 30 rows.
  - 41 % of the page is whitespace.
  - The page has 487 DOM nodes, against 67 on `/dashboard`.
  - Blade render is 31.6 ms p50, against 13.1 ms for the layout-only page.
  - Gzip level 6 brings the page down to 7.2 KB.
- **Impact:** about +18 ms of server render and about +73 KB uncompressed per list view. Measurable but small: the cold LCP is still 404 ms locally.
- **Recommendation:**
  - (a) Make sure the production web server compresses HTML (gzip or brotli). This is deployment config, not app code, and is the biggest win at about −92 % on the wire.
  - (b) Optional: trim the repeated per-row markup, for example the duplicate name link plus "View", and long repeated class strings. Do this only if the list grows past 30 rows per page.

**F2, Low (known and accepted): leading-wildcard search scans the table.** Component: `SubscriberService::paginate()` (`app/Services/SubscriberService.php:27-34`).
- **Evidence (SQLite, 5,000 rows):**
  - Both the count and the select use `SCAN subscribers`.
  - Service time p50: 5.8 ms for name search and 10.9 ms for phone search, against 2.7 ms unfiltered.
  - Median HTTP time: 87–108 ms for search, against 78 ms unfiltered.
- **Impact:** linear in table size. Negligible at 5k rows. PostgreSQL behaviour is **not measured**.
- **Recommendation:** no change now. If the subscriber count reaches tens of thousands, measure on PostgreSQL first. If it's slow there, consider a `pg_trgm` GIN index on `lower(full_name)` and `phone` (out of the current scope).

**Observations, not findings (no demonstrated impact or not part of this feature):**
- OFFSET pagination: the last page (offset 4980) took 1.11 ms on SQLite. No impact at this scale.
- An Employee's `PATCH …/deactivate` runs the route-model-binding query before the `can:` middleware returns 403. That's one extra query, which is negligible.
- These are outside this feature but affect every page:
  - an `UPDATE sessions` (13–19 ms on SQLite) on every authenticated request (`SESSION_DRIVER=database`);
  - 6 font files downloaded on every page load, the same on `/dashboard`.

### 6. Measurement Confidence

| Area | Confidence | Reason |
|---|---|---|
| Browser | Medium | Real headless Edge over CDP, 7 samples per scenario. But local, unthrottled, a dev server without gzip, and no baseline |
| Backend (query counts, call path) | High | Runtime `DB::listen` capture per route; the counts are deterministic and constant across filters and pages |
| Backend (timings) | Medium | 30-sample HTTP runs and 35-sample in-process runs, but OPcache is off and the client shares the host |
| Database | Low | Only SQLite timings and plans. The target PostgreSQL engine, its plans and connections are Not Available |
| Load testing | Low | Local single-process `php -S`, capped at 10 RPS, 15 s stages. Not evidence of capacity |
| Production latency | Not Available | Production database latency: Not measured — production access unavailable. |

### 7. Final Assessment

- **Overall status:** no Critical or High performance issues in the measured local scope.
  - The index uses a constant 5 queries per request (2 from the feature), with no duplicates and no N+1.
  - All 537 measured requests had 0 errors.
  - Sequential medians were 65–108 ms on all routes.
  - Browser: CLS 0, TBT 0, and no heap growth after GC.
- **200 RPS reached:** **No / Not Measured at target.** The 200 RPS ramp wasn't authorized. The local single-process dev server sustained **5 RPS** and saturated at 10 RPS offered (6.9 achieved, P95 6.4 s), which is an environment limit.
- **Critical bottleneck:** No (in the feature code).
- **Essential optimizations:** none required for this phase.
  - F1 (Low): enable HTML compression in production, and optionally trim the row markup.
  - F2 (Low, accepted): trigram index only if PostgreSQL measurements at larger volume justify it.
- **Unmeasured areas and limitations:**
  - PostgreSQL query timings, plans and connections (no psql, local PG not set up).
  - The 200 RPS ramp, sustained, recovery and stress tests (not authorized, no load tool, no staging).
  - Server CPU and RAM (no monitoring).
  - Production DB latency (no access).
  - INP and unused CSS.
  - The baseline for the nav link added to every page (`604b3fc` not checked out).
  - Local numbers are not evidence of production readiness.
- **Final status:** **Partially Measured** (no Critical or High findings in the measured areas).

**Clean-up and safety:**
- Every server and browser process started for this run (PHP on port 8765, headless Edge on 9333) was stopped.
- The scratch database, the Edge profile and the temporary scripts were deleted from the session scratchpad.
- Nothing was written to the repo except this report: `git status`, the `database/database.sqlite` checksum, `storage/framework/views` (70 files) and `storage/logs/laravel.log` (last modified before the run) are all unchanged.
