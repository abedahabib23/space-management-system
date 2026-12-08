---
name: performance-load-testing
description: Measures, analyzes and reports the performance impact of a changed feature in this Laravel web app. It covers real-browser resource use and Web Vitals, backend call and SQL query analysis, database connections, safe read-only production database latency, and controlled direct-HTTP load testing against a 200 RPS target, with baselines, safety stop conditions, measurement confidence and a concise evidence-based report. Use after the functional and unit tests pass for a feature change, or when asked to measure performance or load capacity.
---

# Performance and Load Testing

**Measure, analyze, report, recommend. Never refactor application code.** Every feature change gets a performance assessment **proportional** to what changed. Every number in the report was actually measured, or is explicitly labeled as an estimate or `Not Measured`.

## 0. Principles

- Test only the affected feature: its routes, pages, queries and layers. Never benchmark the whole app for a small change.
- Use a **real browser** for user-facing measurements, and **direct HTTP** (no browser) for load testing.
- Measure real consumption; don't estimate from source code. Keep measured values separate from estimates and assumptions.
- Compare against a baseline when one exists. Never claim an improvement without measured evidence.
- Never invent metrics, report unavailable metrics as `0`, or say a test ran when it didn't.
- Before reaching for any tool, check what is already installed. Never install Composer or NPM packages, profilers or load tools without the user's approval, and never install two tools for the same job.
- Don't change production code to make measuring easier. Temporary instrumentation must be test-only (a test, a tinker session, or a script outside the repo), never committed, and removed afterwards.
- Performance testing is separate from functional and unit testing; don't write or change the PHPUnit suite here.
- No destructive or uncontrolled load. See §5 (safety) and §4 (production).

## 1. Choose the scope

From the task scope and changed files, decide which phases apply and say so in the report:

| Change | Phases |
|---|---|
| Frontend-only (Blade, CSS, JS) | Browser (A). Backend and DB only if behavior reaches the server. |
| Backend-only (controller, service, query) | Backend calls and DB (A.3–A.4) and endpoint load (B). Browser only if page behavior changes. |
| Database-heavy | Query analysis, connections, latency first, then load (B). |
| Major feature or high-traffic endpoint | All phases. |

Check the environment first and record what exists. As of 2026-12-08:
- **Installed:** Microsoft Edge (Chromium, CDP-capable) and Node 22.
- **Not installed:** k6, JMeter, Locust, Artillery, ab, Playwright, Lighthouse, Telescope, Debugbar, `psql`.

Re-check before each run (`command -v k6`, `composer.json`, `package.json`), because tools may have been added since.

## 2. Phase A — Browser and feature performance

### A.1 Setup
- Serve the app (`composer run dev` or `php artisan serve`) and use the same browser, window size, cache state and network conditions for the baseline and the current run.
- Preferred tools, in order:
  1. the project's existing browser-test setup;
  2. Playwright, if installed;
  3. a **Chrome DevTools Protocol** script (Node 22 has `WebSocket` and `fetch` built in) driving headless Edge or Chrome started with `--remote-debugging-port`, using:
     - `Performance.getMetrics`;
     - `Network` events;
     - `Runtime.evaluate` with `performance.getEntriesByType(...)` and `PerformanceObserver` for LCP, CLS, long tasks and event timing;
     - `HeapProfiler.collectGarbage`, then `Runtime.getHeapUsage`.
- Keep temporary scripts **outside the repo** (in the system temp folder). For authenticated pages, sign in with a dedicated **test account** and test data, never a real user.

### A.2 What to measure (only what applies)
- **JavaScript:**
  - files, request count, transfer size vs decoded size;
  - script evaluation and execution time;
  - long tasks (>50 ms) and Total Blocking Time;
  - repeated initialization;
  - duplicate libraries;
  - listeners added again on each interaction.
- **CSS:**
  - files, request count, transfer and decoded size;
  - duplicate stylesheets;
  - unused CSS (CDP `CSS.startRuleUsageTracking`, where available);
  - style recalculation, layout and reflow counts and durations (`Performance.getMetrics`: `RecalcStyleCount`, `LayoutCount`, `LayoutDuration`).
- **Page:**
  - total requests and bytes transferred;
  - images, fonts and third-party resources;
  - DOM node count.
- **Timing:**
  - FCP, LCP, CLS, TTFB, DOMContentLoaded, load event, TBT;
  - INP or event timing for the main interaction, where measurable.
  - Name the source of every metric (for example "CDP PerformanceObserver, headless Edge 13x").
- **Memory and CPU (browser side):**
  - JS heap and tab memory where supported;
  - main-thread busy time and task duration.

### A.3 Memory-leak check
1. Open the page, force GC, record the heap.
2. Do the main interaction N times (for example 10–20), forcing GC and recording the heap each time.
3. Navigate away and back if relevant, force GC, record again.

Report a leak **only** when the heap keeps growing after GC across repeated samples. One snapshot is never evidence.

Keep the terms apart:
- **transfer size** vs **decoded size** vs **browser memory**;
- **browser** memory and CPU vs **server** RAM and CPU. Report them separately.

### A.4 Backend calls caused by the feature
- Count controller → service → service and external HTTP calls **at runtime** where possible: a temporary test-only listener or wrapper, `Http::fake()` recording in a test, or Xdebug or a profiler if one is already installed.
- If exact runtime call counts aren't available, say so and give a clearly labeled **static analysis** count (confidence: Low).
- Flag repeated calls to the same service, calls inside loops, repeated data loading, and expensive operations.
- Never add permanent production instrumentation.

### A.5 Database queries
- Capture the queries for the affected request with a temporary `DB::listen` in a test or tinker session, or `DB::enableQueryLog()` / `DB::getQueryLog()`. Use Telescope or Debugbar only if they are already installed and enabled locally.
- Report:
  - total queries, and the SELECT / INSERT / UPDATE / DELETE split;
  - total and slowest query time;
  - duplicate or identical queries, N+1 patterns, missing or unnecessary eager loading;
  - unnecessary reads, expensive joins and aggregates.
- **Never put bindings or user data in the report.** Show the SQL shape with `?` placeholders.
- Tests run on in-memory SQLite (`phpunit.xml`), while the target is PostgreSQL. Query **counts** carry over; **timings** don't. Measure timings against PostgreSQL (local, staging or performance environment), and label the engine.

### A.6 Database connections
- Use the real engine's read-only views (PostgreSQL, not MySQL):
  - `SELECT count(*), state FROM pg_stat_activity WHERE datname = current_database() GROUP BY state;`
  - `SHOW max_connections;`
  - `pg_stat_database` (`numbackends`, `xact_commit`, deadlocks).
- Report separately:
  - the connections the application opened;
  - the active server connections during the test;
  - the pool size, if any;
  - connection errors, timeouts and wait time where measurable.
- Query count is not connection count.

## 3. Baseline and comparison

- **Baseline:** measure before the change (on the parent commit or stash) when practical. Use the same environment, endpoint, data, browser and config, load profile, duration and method.
- **Change formula:** `Change % = ((New − Baseline) / Baseline) × 100`.
  - For metrics where **lower is better** (time, size, queries, CPU, RAM, errors), a positive change is a regression.
  - For throughput, a positive change is an improvement.
- If there is no baseline, report the current values only. **Don't invent a comparison.**

## 4. Production database latency (read-only, only with access)

- Measure only when production access and monitoring permission exist and the user has **explicitly authorized** it. Otherwise write exactly:
  `Production database latency: Not measured — production access unavailable.`
- Use a small, bounded sample (for example 20–50 samples, one connection at a time) from the production **application server**.
  1. **Connection setup time**: time to open a connection.
  2. **Round-trip time**: a trivial `SELECT 1`, approximately network plus minimal server time.
  3. **Query execution time**: the server-side time for a representative read-only query, from `EXPLAIN (ANALYZE)` on a SELECT only, or from `pg_stat_statements` if it is already enabled.
  4. **Application-observed time**: wall time around the same call.
- Report the average, P50, P95, and P99 when there are enough samples, plus errors and timeouts.
- Never call query execution time "network latency".
- **Forbidden in production:**
  - writes, destructive SQL, migrations, resets;
  - `ANALYZE` on statements that write;
  - config changes;
  - uncontrolled benchmarks, load or stress tests;
  - opening many connections;
  - printing credentials or hosts.
- Never label local or staging numbers as production.

## 5. Phase B — Backend load and stress testing (direct HTTP)

**Target: 200 RPS** on the affected endpoint. It's a target, not an assumption: measure what is actually sustainable and report the gap.

### B.1 Tool
- Use an existing load tool, preferring k6, then JMeter, Locust or Artillery. If none is installed, **stop and ask** the user before installing exactly one (k6 recommended).
- A homemade script must not be presented as a 200 RPS-capable generator unless you show that the load generator itself isn't the bottleneck: the target RPS was actually sent, and the client wasn't saturated.

### B.2 Environment (in this order of priority)
1. A dedicated performance environment.
2. Staging with a production-like setup (PHP-FPM or Octane, PostgreSQL, real cache and queue drivers).
3. **Local, for preliminary checks only.** `php artisan serve` is a single-process dev server, so local numbers are never evidence of capacity.
4. Production: only small, controlled measurements with explicit authorization. **Never run the 200 RPS or stress tests against production.**

### B.3 Pre-flight (record it in the report)
- the target environment, URL and endpoint, and the HTTP method;
- whether the endpoint **writes** data;
- the auth method: a test account session cookie, plus a CSRF token for POST, PUT, PATCH or DELETE;
- the test data and the cleanup plan;
- the available CPU, RAM and DB `max_connections`;
- who else uses the environment;
- the maximum duration of each stage and of the whole test;
- the stop thresholds (B.5).

Write endpoints need isolated test data and a cleanup plan. Never repeatedly run destructive operations, and never use real user accounts or personal data.

### B.4 Scenarios
1. **Baseline:** low RPS for about 1 minute. Record latency, error rate, and server CPU and RAM.
2. **Ramp-up:** for example 10 → 25 → 50 → 100 → 150 → 200 RPS, about 1 minute per step, adjusted to the environment. Stop at the first stop condition.
3. **Sustained:** only if the target was reached safely. Hold it for a controlled period (for example 3–5 minutes), and watch latency stability, CPU, RAM, DB connections and errors.
4. **Recovery:** stop the traffic. Check that CPU and RAM return toward the baseline, connections are released, and no errors continue.
5. **Stress:** **only with explicit permission**, and never where other users or services can be affected. Increase gradually past the sustainable level to find the breaking point, and stop before the environment becomes unstable.

### B.5 Stop conditions (defaults; use the project's own if it defines them)
Stop immediately, and don't increase the load further, when any of these happens:
- the error rate is above 5% for 30 s;
- P95 latency is more than 10× the baseline, or growing without bound;
- CPU is above 90% for 60 s, or RAM above 90%;
- DB connections are above 80% of `max_connections`;
- DB errors or timeouts rise sharply;
- the server becomes unstable;
- other services are affected;
- data changes unexpectedly.

### B.6 Metrics
- **Throughput:** actual RPS, successful RPS, **maximum sustainable RPS** (not the peak), and % of target reached.
- **Latency:** average, P50, P90, P95, P99, max.
- **Reliability:** total, successful and failed requests; 4xx; 5xx; timeouts; connection errors; error %.
- **Server:** CPU %, RAM used and %, peak memory, PHP-FPM worker usage, queue backlog. Measure only with server monitoring access; otherwise write `Not Measured`.
- **Database:** active vs max connections, DB CPU and memory where available, query latency, slow queries, lock waits, connection errors.

Never derive server CPU or RAM from browser data.

### B.7 Running in parallel
Run browser analysis and load testing at the same time only in **isolated** environments that don't share resources. Otherwise run them one after the other. Never run a load test alongside other heavy test suites on the same environment.

## 6. Assessment and confidence

**Performance status, per metric:** Good, Acceptable, Needs Improvement, Critical, or Not Measured. Judge against the baseline, the project's requirements and targets, and its SLOs. Don't invent universal thresholds. With no project threshold, give the value and explain why it may be a concern.

**Measurement confidence, per area** (kept separate from quality):
- **High:** direct runtime measurement with enough repeated samples.
- **Medium:** runtime measurement with few samples or partial instrumentation.
- **Low:** static analysis, indirect estimates, or poor observability.
- **Not Available:** nothing reliable could be collected.

Never declare a feature production-ready from a local browser test or a low-volume load test. Never give a made-up overall percentage. Report percentages only for target achievement or measured change.

## 7. Essential findings

List only findings that have **measured impact**, ordered by priority:
- **Critical:** instability, resource exhaustion, severe latency, high error rates, connection exhaustion, significant memory leaks, or failure to handle the required traffic.
- **High:** significant effect on response time, DB performance, CPU or RAM, throughput or scalability.
- **Medium:** measurable but limited degradation.
- **Low:** minor opportunities with no demonstrated impact.

Each finding gives: priority, affected file or component, the measured problem, evidence, impact, and the recommended fix. **Don't apply fixes.** `coding-agent` implements them once the leader approves.

## 8. Report

Return the report and save it as `docs/<task-name>/YYYY-MM-DD-performance-<short-slug>.md`, next to the task report (see "Task Reports" in `CLAUDE.md`). Include only metrics that apply; write `Not Measured` where something applies but wasn't measured.

```
## Performance Testing Report

### 1. Feature Information
- Feature: · Changed files: · Tested routes/endpoints: · Environment: · Browser and tools: · Date: · Baseline: available / not available

### 2. Browser Performance
| Metric | Baseline | Current | Difference | Status |
|---|---:|---:|---:|---|
(Browser Memory, Browser CPU, JavaScript Size, CSS Size, Network Requests, FCP, LCP, INP, CLS, TTFB — applicable ones only)

### 3. Backend and Database
| Metric | Measured Value | Confidence | Status |
|---|---:|---|---|
(Backend Calls, Database Queries, Duplicate Queries, Slow Queries, Database Connections, Average Query Time, Production DB Latency — label each value local / staging / production)

### 4. Load Testing Results
| Metric | Target | Actual | Status |
|---|---:|---:|---|
| Requests Per Second | 200 | (max sustainable) | |
(Average Latency, P95, P99, Error Rate, CPU Usage, RAM Usage, DB Connections)

### 5. Essential Findings
(priority · evidence · impact · file/component · recommended optimization)

### 6. Measurement Confidence
| Area | Confidence | Reason |
|---|---|---|
(Browser, Backend, Database, Load Testing, Production Latency)

### 7. Final Assessment
- Overall status · 200 RPS reached: yes / no (max sustainable X RPS) · Critical bottleneck: yes / no · Essential optimizations · Unmeasured areas and limitations
- Final status: Passed | Passed with Warnings | Performance Issues Found | Blocked | Partially Measured
```

If a phase couldn't run safely or the tools are missing, mark it **Not Measured** or **Blocked** and give the reason. Never skip it silently, and never fill it with estimates.
