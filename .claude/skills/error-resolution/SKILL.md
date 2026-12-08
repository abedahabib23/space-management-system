---
name: error-resolution
description: Evidence-based diagnosis and repair of errors in this Laravel web app (exceptions, failing tests, SQL, validation, authorization, route, Blade and JavaScript errors). It inspects the error before editing, fixes the root cause with the smallest change, verifies the failing scenario right away, widens to related features only on evidence, tracks attempts to avoid going round in circles, stops and escalates instead of guessing, and records non-obvious causes in docs/GOTCHAS.md. Use whenever an error, exception or failing test appears, during a task or on its own.
---

# Error Resolution

**Understand the error before editing. Fix the cause, not the symptom. Verify at once. Never repeat a failed attempt without new evidence.**

This skill works inside the project's existing contracts:
- `quick-development` for scope: minimal reads, minimal changes, no scope creep;
- `docs/FEATURE.md` for features and their relationships (§D shared components, §H feature relationships);
- `docs/ARCHITECTURE.md` for layers and standards (§13 covers error handling and responses, §16 known inconsistencies).

Don't assume tools or structure the project doesn't have. Check before you rely on them.

The best diagnosis is not the one that reads the most files. It's the one that reaches the real cause in the fewest evidence-backed steps.

## 1. Inspect the error (before any edit)

1. Read the **whole** error message: the type, the message, the previous exceptions.
2. Read the stack trace, if there is one. Find the first frame in application code (`app/`, `routes/`, `resources/views/`, `database/`), not in `vendor/`.
3. Identify the file, the line and the operation that failed.
4. Read the code at that location and what it directly calls.
5. Check the inputs, data and state that led there: request payload, route parameters, authenticated user, database records, config and environment.
6. Check the most recent related change, if available (`git diff`, `git log -p -- <file>`).
7. If the error resembles a known problem, search `docs/GOTCHAS.md` (see §6).
8. Decide the actual cause, or the strongest cause the evidence supports.

The error message is often a consequence, not the cause. The cause can sit in another layer: a wrong relationship surfaces in a view, a missing migration surfaces as a SQL error, and a misnamed field surfaces as a validation failure.

Write a short diagnosis before editing:

- **Error:** what failed.
- **Location:** file, line, operation.
- **Root Cause:** the actual cause.
- **Evidence:** what supports it: a trace frame, a log line, a query, data, a reproduction.
- **Fix Strategy:** the smallest change that addresses it.

If the evidence isn't enough to name a cause, gather more evidence (§4) instead of editing. Don't widen exploration to unrelated files without evidence.

## 2. Targeted fix

1. Fix the root cause directly, in the layer that owns it.
2. Make the smallest change that resolves it.
3. Keep the patterns of `docs/ARCHITECTURE.md` and the boundaries of the feature in `docs/FEATURE.md`.
4. If the fix belongs in another layer, check how the layers connect before changing it.
5. Don't:
   - refactor;
   - add dependencies or layers;
   - hide the error with `try`/`catch`, `@`, `?->`, `??`, default values or fallbacks that only silence the symptom;
   - add temporary workarounds that leave the cause in place.

## 3. Quick verification (right after the fix)

1. Re-run **the same scenario** that produced the error: the failing test (`vendor/bin/phpunit --filter=...`), the request, the command or the page.
2. Confirm that the error is gone.
3. Confirm that the expected behavior now works. An error that has disappeared is not proof by itself.
4. Confirm that no new error related to the change appears.

Use existing tests and project tools. Don't run the full suite for a local error. Widen the run only when the change touches a shared component, the schema or several features.

- **Passed:** go to §5, document it only if it qualifies, and report (§9).
- **Same or a similar error:** log the attempt (§3B), analyze why it failed, then go to §3A.

### 3A. Related feature investigation

Use this when the error survives the fix, or when a similar error suggests the problem lies deeper than the edited file. It is a bounded investigation, not a project-wide re-analysis.

**A. Identify related features.** In `docs/FEATURE.md`, find the main feature and the features related to it (§D, §H). Look only at the relationships that could cause this error, as the evidence suggests:
- callers and consumers of the feature;
- routes and their parameters;
- controllers and services;
- models and relationships;
- Form Requests and validation;
- gates, policies and middleware;
- Blade and JavaScript, when directly involved;
- queries and migrations, when the data looks wrong;
- shared components and services.

**B. Build a small context map** of the path the error travels, for example `Route → Form Request → Controller → Service → Model → DB`, or `Feature A → shared service → Feature B`. On it, mark:
- where the problem starts;
- where the data changes hands;
- the layer where it breaks;
- which features it affects;
- the suspected relationship.

**C. Check the integration points** on that map:
- field names and data types;
- the shape of the data passed between layers;
- return types;
- validation rules vs the data actually used;
- model relationships and keys;
- route names and parameters, including scoped bindings;
- duplicated or conflicting shared logic;
- data state that differs between features;
- auth and authorization;
- AJAX or JavaScript calls, when they are involved.

Don't call it an integration issue just because the error repeated. Prove it on the map.

**D. Fix in the right place and test the integration.**
1. Fix the problem where it actually is.
2. Re-run the original scenario.
3. Test the directly related integration.
4. Test another feature only if it really depends on what changed.

Don't turn this into a test of every feature.

## 3B. Anti-loop protection

### Attempt log

Keep a short log for the current error, in your working notes and in your report:

| # | Hypothesis | Evidence | Change | Test result | What it taught us |
|---|---|---|---|---|---|

Never re-test a hypothesis that has already failed unless new evidence justifies it, and say what that evidence is.

### Retry budget (default)

1. One diagnosis (§1) before any edit.
2. **Fix attempt 1**, with quick verification (§3).
3. If it fails: analyze **why** it failed, then do the related feature investigation (§3A).
4. **Fix attempt 2**, based on that wider diagnosis.
5. If it still fails: **stop and escalate**. Don't start a third round of the same kind of trial and error.

Significant new evidence, such as a new trace or a new log line, may justify one more attempt. Record it in the log. The budget exists to stop repeated, useless attempts, not to block a solution that is clearly in reach.

Under `development-leader`, these two attempts are the same as its two correction rounds. They aren't extra rounds.

### No blind experimentation

Never:
- change several files at random to see what works;
- change config or `.env` without evidence;
- try several conflicting fixes at once without testing each hypothesis;
- rewrite a whole service or controller for a local error;
- add dependencies or install tools just to make diagnosis easier;
- change the database schema without proving it is needed;
- repeat the same fix with cosmetic changes;
- move on from a failed test without analyzing its output.

Every edit has a stated reason and a test.

### Stop and escalate

When you can't find the cause with confidence, stop editing and report:
1. the original error;
2. the causes you ruled out, and how;
3. the attempt log and its results;
4. the evidence you have;
5. the missing information or access;
6. the best next step.

Never claim it is fixed without verification. If the data or production could be at risk, stop **before** the risky action and ask for approval. Never run `migrate:fresh`, delete data, or touch production to diagnose.

## 4. Diagnostic techniques (pick by error type)

Use only what the error calls for:

| Problem | Look at |
|---|---|
| Laravel exception | The stack trace; `storage/logs/laravel.log` (`LOG_STACK=single`); `php artisan pail` to tail logs live (`laravel/pail` is installed) |
| SQL error | The query and its bindings; the migrations and the actual schema; `DB::enableQueryLog()` / `DB::getQueryLog()` in `php artisan tinker` |
| N+1 or extra queries | The query log; eager loading (`with()`), `preventLazyLoading` behavior |
| Validation error | The Form Request rules vs the submitted fields; the session errors returned to the form |
| Authorization (403) | The Form Request's `authorize()`, the gate or policy, the route middleware |
| Route error (404, 405, missing parameter) | `routes/web.php`; `php artisan route:list --except-vendor --path=<segment>`; route-model binding and `->scoped()` |
| Blade / view error | The variables passed by the controller (`compact`); the compiled view path in the trace |
| JavaScript or asset error | The browser console and network tab (Edge DevTools); `npm run build` or the Vite dev server output |
| Data inconsistency | Model relationships and casts; the actual records (`tinker`, read-only) |
| Test fails but the app works (or the reverse) | The environment: tests use in-memory SQLite (`phpunit.xml`), the app targets PostgreSQL. Check SQL dialect differences, case sensitivity, enum and JSON columns |
| Config or environment | `php artisan about`, `php artisan config:show <file>`; stale caches (`php artisan optimize:clear` only on a local environment) |
| Performance-related error (timeouts, memory) | Hand the measurement to `performance-tester` under `development-leader`; don't load-test to diagnose |

Tools that aren't installed: Playwright, Telescope, Debugbar, k6, `psql`. Use what exists. Don't install a tool to diagnose without the user's approval.

## 5. Record non-obvious problems in `docs/GOTCHAS.md`

After a verified fix, add an entry only if the knowledge would save time later:
- the cause isn't clear from the error message;
- the cause is far from where the error appeared;
- features interact in a non-obvious way;
- the cause is easy-to-forget Laravel, PHP, PostgreSQL/SQLite or JavaScript behavior;
- the fix is what prevents it from coming back;
- it's a recurring error pattern in this project.

Don't record typos or obvious errors.

**Before adding:** read the file, search for a similar entry (error type, feature, file), and **update** a matching entry instead of duplicating it. Add a new entry only if it's different or adds knowledge. Number entries in sequence (`GOTCHA-001`, `GOTCHA-002`, ...).

Entry format:

```markdown
### [GOTCHA-XXX] Short title

- **Category:** Backend / Frontend / Database / Integration / Configuration / Other
- **Severity:** Low / Medium / High
- **Flag:** `NON_OBVIOUS_ROOT_CAUSE` (only when the cause is remote or unexpected)
- **Affected Feature:** name as in `docs/FEATURE.md`
- **Symptom:** how it showed up
- **Root Cause:** the actual cause
- **Why It Happened:** why
- **Solution:** what fixed the cause
- **Prevention:** how to avoid it
- **Related Files:** `path:line`, when useful
```

Only verified facts. Never record secrets, credentials, `.env` values or user data.

Who writes it: the session or `coding-agent` that made the fix. `test-engineer` and the read-only agents report the entry they propose instead.

## 6. Learn from earlier gotchas

When a new error starts, search `docs/GOTCHAS.md` when the error looks familiar or a search would help: by exception type, message fragment, feature or file. A match is a **starting hypothesis**, not an answer. Confirm that the current conditions match before reusing the documented fix, and don't apply it if the context differs.

## 7. Roles in the development workflow

- **`development-leader`:** sends the error to `coding-agent` with an error brief: the error and trace, the context, the related files, the test output and the attempt log so far. It allows a local fix, or the related feature investigation when several features are involved. It never asks for a repeat of a failed attempt without a new diagnosis. It confirms the quick verification. It decides whether the fix needs a code review, a security review or more tests, and has `coding-agent` record a gotcha when one qualifies.
- **`coding-agent`:** treats an error as a diagnosis task, not a new feature. It follows §1 to §3B and widens beyond the frozen scope only when the evidence proves a link to another feature. It then reports that as a scope change with the reason.
- **`test-engineer`:** for a failing test, decides first whether the **test** or the **application** is wrong, and checks the test before suspecting production code. It never weakens a test, changes its expectation, or skips it just to make it pass. A production defect is reported with the diagnosis (§1), not fixed.
- **Reviewers** stay read-only. Hiding an error, for example with a `try`/`catch` that swallows it, is a review finding.

## 8. Efficiency rules

1. Start at the nearest likely source, and widen step by step on evidence.
2. Use `docs/FEATURE.md` to find relationships, not to scan the project.
3. Open the closest similar module only when you need the pattern.
4. Don't re-read files that haven't changed. Don't run unrelated tests.
5. Rank competing hypotheses by the strength of their evidence and the cost of checking them, and test the cheapest strong one first.
6. Don't jump to remote possibilities before the nearer evidence is exhausted.
7. Keep notes and reports short. Don't document what has no future value.

## 9. Error resolution summary

End with:

```markdown
### Error Resolution Summary
- **Status:** RESOLVED / PARTIALLY_RESOLVED / UNRESOLVED / BLOCKED
- **Original Error:**
- **Root Cause:**
- **Affected Feature:**
- **Files Changed:**
- **Fix Applied:**
- **Verification:** command(s) run and their actual result
- **Related Features Tested:** or "None needed", with the reason
- **Attempts:** the attempt log, when there was more than one attempt
- **GOTCHAS Updated:** Yes (GOTCHA-XXX) / No / Not Needed
- **Remaining Issues:**
```

- `RESOLVED`: fixed **and** the affected behavior verified. An error message that has disappeared isn't enough.
- `PARTIALLY_RESOLVED`: part of it is fixed; say what remains.
- `UNRESOLVED`: no confirmed fix; include the escalation report.
- `BLOCKED`: needs information, access or an environment that isn't available.

This summary is part of the current task's output. It doesn't replace the task report in `CLAUDE.md`: a bug fix the user asked for still gets one. An error fixed along the way inside a larger task goes into that task's report, not a separate one.
