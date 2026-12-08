## Performance Testing Report

### 1. Feature Information

- **Feature:** Phase 0 Foundation: Breeze (Blade) auth, the `EnsureUserIsActive` web-group middleware, staff management (Admin), and role Gates.
- **Changed files (scope given in the brief):**
  - `routes/web.php`, `routes/auth.php`, `bootstrap/app.php`;
  - `app/Http/Middleware/EnsureUserIsActive.php`, `app/Services/StaffService.php`, `app/Http/Controllers/StaffController.php`;
  - `app/Http/Requests/Staff/*`, `app/Http/Requests/Auth/LoginRequest.php`, `app/Providers/AppServiceProvider.php`;
  - `resources/views/{auth,layouts,components,staff,profile}/*`, `resources/css/app.css`, `resources/js/app.js`.
- **Tested routes:**
  - `GET /`, `GET /login`, `POST /login`, `POST /logout`, `GET /dashboard`, `GET /profile`;
  - `GET /staff`, `GET /staff?page=4`, `GET /staff/create`, `POST /staff`, `PATCH /staff/{user}/deactivate`;
  - the deactivated-session path through `EnsureUserIsActive`.
  - `PATCH /profile` was not exercised.
- **Environment:** local only.
  - Server: `php artisan serve` on `127.0.0.1:8765`, PHP 8.4.27 ZTS on Windows 11, 12 logical CPUs. OPcache is loaded but `opcache.enable_cli=0`, so the dev server recompiles PHP on every request. Xdebug is off.
  - App settings: `APP_DEBUG=true`, `SESSION_DRIVER=database`, `CACHE_STORE=database`.
  - Database: a scratch SQLite file in the system temp folder, set through the process env. `.env` and `database/database.sqlite` were not touched.
  - Data: 1 admin (seeded by `AdminSeeder` from env vars, test values only), 30 active employees, 3 inactive employees (`UserFactory`), and 3 extra employees created by the `POST /staff` measurements. 37 users in total.
  - PostgreSQL is not set up locally, and `psql` is not installed. **SQLite timings do not transfer to pgsql**; query counts do.
- **Browser and tools:**
  - Headless Microsoft Edge 158.0.4370.61 driven by a Chrome DevTools Protocol script on Node 22.23.2, viewport 1366×768, cache disabled.
  - Node `fetch` for HTTP latency samples.
  - A scratch PHP script that boots the app, sends requests through the HTTP kernel and records queries with the `QueryExecuted` listener.
  - No load tool is installed (k6, JMeter, Locust, Artillery, ab: none). Playwright and Lighthouse are not installed.
- **Date:** 2026-12-08.
- **Baseline:** not available.
  - Commit `e8b03cc` (stock scaffold) was not checked out, as instructed.
  - Only `/` existed there. The nearest measured proxy: `EnsureUserIsActive` was removed from the `web` group **in-process only**, and query counts were compared (§3).
  - At baseline, `resources/js/app.js` was a comment-only file (`//`). `vite.config.js` (including the `bunny()` fonts) and `welcome.blade.php` are unchanged since `e8b03cc`.

### 2. Browser Performance

Source: CDP `PerformanceObserver` (LCP, CLS, long tasks), Navigation Timing, `Performance.getMetrics`, `Network.*` events, and `Runtime.getHeapUsage` after `HeapProfiler.collectGarbage`. 3 cold loads per page with cache disabled. Run 1 of `/login` was also the browser's first page load.

| Metric | Baseline | `/login` (runs 1 / 2 / 3) | `/staff` as admin (runs 1 / 2 / 3) | Status |
|---|---:|---:|---:|---|
| TTFB (ms) | Not Measured | 401 / 203 / 262 | 229 / 246 / 242 | Acceptable for the local dev server (see §3 latency) |
| FCP (ms) | Not Measured | 1308 / 356 / 444 | 508 / 476 / 416 | Acceptable |
| LCP (ms) | Not Measured | 1308 / 356 / 444 | 508 / 476 / 416 | Acceptable |
| DOMContentLoaded (ms) | Not Measured | 650 / 324 / 406 | 341 / 390 / 410 | Acceptable |
| Load event (ms) | Not Measured | 776 / 355 / 440 | 404 / 470 / 413 | Acceptable |
| CLS | Not Measured | 0 / 0 / 0 | 0 / 0 / 0 | Good |
| TBT (long tasks >50 ms) | Not Measured | 80 ms (1 task, first load only) / 0 / 0 | 0 / 5 ms (1 task) / 0 | Good |
| Script duration (ms) | Not Measured | 9.4 / 6.7 / 5.4 | 12.5 / 37.0 / 33.1 | Good |
| Layout count / duration | Not Measured | 2–3 / 18–115 ms | 2–3 / 38–50 ms | Good |
| Network requests | Not Measured | 10 | 10 | See finding P-2 (6 of them are fonts) |
| Transfer size (uncompressed dev server) | Not Measured | 251,641 B | 275,859 B | Acceptable |
| Document size | Not Measured | 9,261 B decoded | 33,479 B decoded | Acceptable |
| DOM elements | Not Measured | 36 | 157 | Good |
| JS heap after GC | Not Measured | ~0.74 MB | 1.58–1.73 MB | Good |
| Third-party requests | n/a | **0** | **0** | Good: no `fonts.bunny.net` request; all fonts come from `/build/assets` |
| INP / event timing | Not Measured | Not Measured | Not Measured | No interaction timing instrumented |

- **Memory-leak check (`/staff`):**
  - Method: the Alpine user dropdown was toggled 20 times, with a forced GC and a heap reading every 5 toggles.
  - Heap after GC: 1,730,612 → 1,791,704 → 1,829,032 → 1,832,436 → 1,839,792 B. The steps were +61 KB, +37 KB, +3 KB and +7 KB, so growth is flattening.
  - JS event listeners did not grow: 17 after the toggles, against 17–27 on page loads.
  - **No leak evidence.**
- **Request breakdown (`/staff`):**
  - Document 34,575 B;
  - CSS `app-DsqfFcKZ.css` 69,683 B;
  - JS `app-6TRizSwQ.js` 54,504 B;
  - 6 fonts, 116,941 B in total: 3 × woff2 and 3 × woff;
  - `favicon.ico` 156 B.
  - `/login` is the same apart from the document.
  - `php artisan serve` sends no compression, so transfer size ≈ decoded size here.

**Asset sizes (`public/build/assets`, measured from the files; gzip -9 and brotli computed with Node zlib):**

| Asset | Raw | gzip | brotli |
|---|---:|---:|---:|
| `app-DsqfFcKZ.css` (Tailwind v4 + `@tailwindcss/forms`) | 69,524 B | 13,547 B | 11,182 B |
| `app-6TRizSwQ.js` (Alpine.js; the baseline entry was a comment-only file) | 54,346 B | 18,922 B | 17,170 B |
| `fonts-C9MNnjVw.css` (not requested: `@fonts` inlines the `@font-face` rules) | 2,352 B | 380 B | 320 B |
| `instrument-sans-{400,500,600}-normal-*.woff2` (preloaded) | 16,860 / 17,232 / 17,408 B | ≈ raw | ≈ raw |
| `instrument-sans-{400,500,600}-normal-*.woff` | 21,240 / 21,652 / 21,676 B | ≈ raw | ≈ raw |

### 3. Backend and Database

**Queries per request.** Each count comes from one request per fresh process, through the HTTP kernel, with the real session cookie. SQL shapes only, with no bindings. Engine: SQLite (local scratch).

| Route (user) | Status | Queries | S/I/U/D | Queries in order |
|---|---|---:|---|---|
| `GET /` (guest, no cookie) | 200 | 3 | 2/1/0/0 | `select * from sessions where id=?` ×2 (session read, then the write-path existence check), `insert into sessions`. **0 user queries.** |
| `GET /login` (guest, no cookie) | 200 | 3 | 2/1/0/0 | Same as `/`. **0 user queries.** |
| `GET /` (admin) | 200 | 3 | 2/0/1/0 | sessions select, `select * from users where id=? limit 1`, `update sessions` |
| `GET /dashboard` (admin) | 200 | 3 | 2/0/1/0 | sessions select, users by id (1×), `update sessions` |
| `GET /profile` (admin) | 200 | 3 | 2/0/1/0 | Same as `/dashboard` |
| `GET /staff` (admin) | 200 | 5 | 4/0/1/0 | sessions select, users by id, `select count(*) as aggregate from users`, `select id,name,email,role,is_active from users order by id desc limit 5 offset 0`, `update sessions` |
| `GET /staff?page=4` (admin) | 200 | 5 | 4/0/1/0 | Same, with `offset 15` |
| `GET /staff/create` (admin) | 200 | 3 | 2/0/1/0 | sessions select, users by id, `update sessions` |
| `POST /staff` (valid) | 302 → `/staff` | 5 | 3/1/1/0 | sessions select, users by id, `select count(*) from users where email=?` (unique rule), `insert into users`, `update sessions` |
| `POST /staff` (invalid) | 302 back | 3 | 2/0/1/0 | The unique DB check is skipped once the `email` rule fails |
| `PATCH /staff/{user}/deactivate` | 302 → `/staff` | 5 | 3/0/2/0 | sessions select, users by id (auth user), users by id (route-model binding, a **different** id, so not a real duplicate), `update users set is_active, updated_at`, `update sessions` |
| `POST /login` (valid) | 302 → `/dashboard` | 8 | 4/1/0/3 | sessions select, `select * from cache where key in (?)` (throttle), `select * from users where email=? and is_active=? limit 1`, `delete from sessions` (regenerate), `delete from cache where key in (?,?)` ×2 (`RateLimiter::clear`, two different keys), sessions select, `insert into sessions` |
| `POST /logout` | 302 → `/` | 5 | 3/1/0/1 | sessions select, users by id, `delete from sessions`, sessions select, `insert into sessions` |
| `GET /dashboard` (session of a user deactivated mid-session) | 302 → `/login` | 6 | 3/1/1/1 | sessions select, users by id, `update users set remember_token` (the guard's logout), `delete from sessions`, sessions select, `insert into sessions`. Runs once per session, then the user is out. |

**`EnsureUserIsActive` overhead.** Measured by removing it from the `web` group in-process with `Router::removeMiddlewareFromGroup`. No code was changed.

| Route | With middleware | Without | Extra queries |
|---|---:|---:|---:|
| `GET /` (admin) | 3 | 3 | **0**. The welcome view's `@auth` already resolves the user. |
| `GET /dashboard` (admin) | 3 | 3 | **0**. It reuses the guard's cached user. |
| `GET /login` (guest) | 3 | 3 | **0**. A guest session has no login key, so there is no user lookup. |

Warm in-process time over 40 iterations, p50, with vs without the middleware:
- `/dashboard`: 50.2 vs 45.9 ms (run 1) and 49.4 vs 50.2 ms (run 2).
- `/login`: 31.3 vs 19.7 ms (run 1) and 17.8 vs 17.3 ms (run 2).

The run-to-run noise is larger than any difference, so **the time overhead can't be told apart from noise** (Low confidence). In those loops the guard caches the user across iterations, so they are used for timing only, not for query counts.

| Metric | Measured Value | Confidence | Status |
|---|---:|---|---|
| Backend calls | Per route as in the table above. `StaffService::paginate()` 1× per `/staff`, `create()` 1× per POST, `deactivate()` 1× per PATCH. No calls in loops. Gates are closures on `$user->role` and run no queries (none appear in the logs). | Medium (runtime query capture; service calls taken from code and confirmed by the queries) | Good |
| Database queries | 3 (guest pages, simple auth pages), 5 (`/staff`, staff writes, logout), 8 (login) — local | High (direct capture, deterministic) | Good. Matches the expected session + user + count + page shape for `/staff`. |
| N+1 / duplicate queries | None. The repeated statements are the stock session handler (read plus write-path existence check), the route-model binding on a different id, and the rate limiter clearing 2 different keys. | High | Good |
| Slow queries | None from the app. Reads take 0.3–1.0 ms once warm. The first session read of a fresh process took 3.7–16 ms (cold file open). Writes (`insert/update sessions`, `insert/update users`) took **14–27 ms each** on SQLite on Windows. | Medium (local SQLite; not transferable to pgsql) | Acceptable locally. See P-1. |
| Average DB time per request | `/staff` 21.3–21.8 ms, of which ~16 ms is the session UPDATE. Simple auth pages 19.9–21.6 ms. `POST /login` 71.8 ms. Local SQLite. | Medium | Acceptable locally |
| HTTP latency, sequential via `php artisan serve` (2 runs × 20 samples per route after 1 warm-up, ≤4 RPS; local SQLite) | p50 / p95 in ms, run 1 → run 2: `/` 123/492 → 143/244 · `/login` 115/319 → 134/183 · `/dashboard` 146/424 → 161/271 · `/profile` 255/373 → 181/314 · `/staff` 108/234 → 193/330 · `/staff?page=4` 254/624 → 201/333 · `/staff/create` 152/215 → 265/529 · `POST /login` (n=5) p50 740 → 1716, max 939 → 3470 | **Low.** The dev server has no OPcache, is single-process, and the machine is shared, so run-to-run swings of ~2× make per-route differences meaningless. | Not representative of capacity |
| Password hashing | One `password_hash` at bcrypt cost 12 = **~778 ms** in this PHP build. It dominates `POST /login` and `POST /staff` (in-process cold 1.8–4.3 s). | Medium (1 direct sample plus consistent route timings) | See P-3 |
| Database connections | SQLite file: there are no server-side connections to count. `pg_stat_activity` and `max_connections`: Not Measured (no PostgreSQL, no `psql`). | Not Available | Not Measured |
| Production DB latency | Production database latency: Not measured — production access unavailable. | Not Available | Not Measured |

### 4. Load Testing Results

| Metric | Target | Actual | Status |
|---|---:|---:|---|
| Requests per second (max sustainable) | 200 | Not Measured | Not Measured: needs owner approval, a staging or performance environment (PHP-FPM/Octane with OPcache + PostgreSQL), and one load tool (k6 recommended). None is installed. |
| Average latency / P95 / P99 under load | n/a | Not Measured | Same reason. Only sequential samples were taken (§3). |
| Error rate | <5% | **0%** across ~330 sequential local requests (all 200 or the expected 302) | Good (low volume only) |
| CPU usage / RAM usage | n/a | Not Measured | No server monitoring. Client-side or browser data is not used as a substitute. |
| DB connections | <80% of `max_connections` | Not Measured | No PostgreSQL |

No ramp, sustained, recovery or stress scenario ran (not authorized). No stop condition was reached.

### 5. Essential Findings

There are no Critical, High or Medium findings.

- **P-1 · Low · Session writes on every web request (`SESSION_DRIVER=database`; stock config, pre-existing).**
  - Evidence: every measured request writes the `sessions` table. Logged-in requests do 1 `UPDATE`. Guests without a cookie do 2 `SELECT`s and 1 `INSERT`, which creates a new row per cookieless hit (for example bots or link checkers on `/` and `/login`). On scratch SQLite, that write is 14–21 ms of the ~21 ms of DB time per request.
  - Impact: at the 200 RPS target, that is ≥200 session writes/s on one table. The SQLite timing doesn't transfer to pgsql, and the real impact is unknown until the staging ramp runs.
  - Component: `config/session.php` / `.env` `SESSION_DRIVER`; Laravel's `DatabaseSessionHandler`.
  - Recommendation: during the approved staging ramp, watch pgsql write latency and the size of the `sessions` table. Only if it becomes a hotspot, let the owner decide on a cache-backed session driver. No change now.
- **P-2 · Low · Each font weight is downloaded twice, as woff2 and as woff (pre-existing `vite.config.js` `bunny()` fonts; now on every auth and staff page through `@fonts` in `layouts/app` and `layouts/guest`).**
  - Evidence: CDP shows 6 font requests per cold load (3 × woff2 preloaded plus 3 × woff, about 65 KB extra). The inlined CSS declares separate `@font-face` blocks with identical descriptors for the woff2 and the woff file, so Chromium fetches both.
  - Impact: 3 extra requests and ~65 KB on a first visit. The file names are content-hashed and cacheable, so repeat visits are unaffected if the real web server sets long cache headers. The effect on FCP was not isolated.
  - Component: `vite.config.js` (`laravel-vite-plugin/fonts` `bunny('Instrument Sans', …)`). The plugin's remote-font options have no format filter.
  - Recommendation: if desired, serve woff2 only (for example a local font definition with woff2 files only, or an upstream plugin option if one appears), then measure the request count again. Optional.
- **P-3 · Low (expected security cost) · bcrypt cost 12 dominates login and staff-create latency.**
  - Evidence: one hash takes ~778 ms in this PHP 8.4 ZTS build. `POST /login` p50 was 740–1716 ms over HTTP. `POST /staff` took 1.8–4.3 s in-process, cold.
  - Impact: each PHP worker can handle only ~1 login or staff creation per second on this hardware. This is a security trade-off, not a defect.
  - Component: `BCRYPT_ROUNDS=12` (the Laravel default), `Hash` (bcrypt).
  - Recommendation: **don't lower it without security-reviewer sign-off.** Measure the hash time on staging hardware. Keep the 200 RPS target for read endpoints (`/staff`, `/dashboard`) and size login traffic separately in the load plan.

**Observation (environment, not a finding):** `opcache.enable_cli=0` and `php artisan serve` mean every request recompiles PHP. That explains 100–300 ms medians on pages whose DB time is ~20 ms. Real latency needs PHP-FPM or Octane with OPcache.

### 6. Measurement Confidence

| Area | Confidence | Reason |
|---|---|---|
| Browser | Medium | Real headless Edge via CDP, 3 cold loads per page, local dev server. No INP. Mobile or throttled network not tested. |
| Backend (query counts, middleware overhead) | High | Direct runtime capture per route. The with/without-middleware comparison is deterministic. |
| Backend latency | Low | Single-process dev server, no OPcache, shared machine, about 2× run-to-run variance |
| Database (timings, connections) | Low / Not Available | Timings come from local SQLite and don't transfer to the pgsql target. Connections: no PostgreSQL. |
| Load testing | Not Available | Not authorized. No tool, no staging. |
| Production latency | Not Available | No production access (not authorized) |

### 7. Final Assessment

- **Overall status:** no performance regression or bottleneck was found in what could be measured.
  - Query counts match the expected minimum for each route.
  - `EnsureUserIsActive` adds 0 queries: guests on `/` and `/login` get 0 user queries, and logged-in users get exactly one user lookup, which is the guard's.
  - `/staff` runs session + user + count + one 5-row page select, with no N+1.
  - Gates run no queries.
  - The browser pages have CLS 0, near-zero TBT, 0 third-party requests (no `fonts.bunny.net`), and no heap-growth evidence.
- **200 RPS reached:** Not Measured. Max sustainable RPS: Not Measured.
- **Critical bottleneck:** none found (within the local, low-volume scope).
- **Essential optimizations:** none required now. P-1 and P-3 are things to watch in the staging ramp. P-2 is optional.
- **Unmeasured areas and limitations:**
  - **Needs approval:** the 200 RPS ramp, sustained, recovery and stress tests (owner approval plus staging plus a load tool, k6 recommended).
  - **Needs PostgreSQL:** pgsql query timings and connections (no local PostgreSQL, no `psql`).
  - **Not measured in this run:**
    - server CPU and RAM (no monitoring);
    - INP;
    - `PATCH /profile`;
    - a baseline comparison of `/` against `e8b03cc` (not checked out, as instructed; replaced by the in-process middleware-removal proxy);
    - the baseline CSS size (the baseline wasn't built).
  - **Not available:** production latency (no access).
- **Final status: Partially Measured.** Within the measured scope, the result is Passed with Warnings: Low findings only.

**Cleanup:** the dev server on port 8765 and the headless Edge were stopped. The scratch scripts, cookie jars, SQLite DB and Edge profile were deleted from the system temp scratchpad. No application code, config, `.env`, migration, test or `database/database.sqlite` was changed. An unrelated `php artisan serve` on `127.0.0.1:8000`, which was already running and not started by this test, was left untouched.
