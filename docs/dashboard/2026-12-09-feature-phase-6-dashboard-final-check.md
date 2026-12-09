# Phase 6: Dashboard and final check

## 1. Description

**Requested:** Phase 6 of `docs/plan/ROADMAP.md`, the last phase:
- SM-601: the FR-07 dashboard;
- SM-602: one acceptance test per AC-1…AC-15;
- SM-603: a final security review of every role check and money path, plus the docs update.

**Delivered:**
- **Dashboard:** six counts, each linking to its list.
- **Admin-only payment totals** for a chosen range: total, count, per-method split, and the total still owed.
- **Subscriptions page:** three new tabs (Awaiting payment, Active, Frozen).
- **Tests:** 31 acceptance tests covering all 15 ACs, and 27 dashboard tests.
- **Final security review:** Needs Attention, Lows only; AC-15 holds.
- **Docs:** `ARCHITECTURE.md` and `FEATURE.md` updated.

**Owner decisions** (SRS §9, approved 2026-12-09):

| Decision | Rule |
|---|---|
| D-30 | Every count links to its list, so the Subscriptions page gets three new tabs. |
| D-31 | Admin totals use a default range of this month so far. They show confirmed payments by `paid_on` (total, count, per method) and the total owed. |
| D-32 | The "Has remaining balance" tab stays open to all staff. Only the dashboard sums are Admin-only. |

**How it was built:**
- **Plan and code:** `development-leader`, stopping after its self-checks.
- **Reviews:** code and security reviews ran in separate read-only sessions.
- **Fixes and docs:** done in the main session.
- **Tests:** written by `test-engineer`.

**Status:** Completed with warnings. Nothing has run on PostgreSQL, so row locks and concurrency are unverified; there is no load test.

## 2. Edited files

**Created**
- `app/Http/Controllers/DashboardController.php`: computes the totals only when `can('view-payment-totals')`.
- `app/Services/DashboardService.php`: `counts()` and `paymentTotals($from, $to)`.
- `app/Http/Requests/Dashboard/IndexDashboardRequest.php`: validates `from`/`to` for Admins only. Both dates or neither, `to` ≥ `from`, years 2000–2099.
- Tests:
  - `tests/Feature/Dashboard/DashboardTest.php`
  - `tests/Feature/Acceptance/AcceptanceCriteriaTest.php`
- `docs/dashboard/` (this report)

**Modified**
- `routes/web.php`: `/dashboard` now goes to the controller; the name and middleware are unchanged.
- `app/Services/SubscriptionService.php`:
  - status tabs in `paginate()`;
  - `whereNearExpiry()`, shared by the default tab and the count;
  - new `countNearExpiry()` and `totalOwed()`.
- `app/Http/Requests/Subscription/IndexSubscriptionRequest.php`: six `view` values.
- `app/Services/PaymentService.php`: `void()` runs in a transaction with the subscriber row locked (security review fix).
- `resources/views/dashboard.blade.php`: replaces the Breeze placeholder. Two cards per row on phones, three on desktop.
- `resources/views/subscriptions/index.blade.php`: three tabs and their empty states.
- `lang/ar.json`, `lang/ar/validation.php`:
  - the new strings;
  - `from`/`to` named "بداية الفترة" and "نهاية الفترة";
  - the unused "You're logged in!" key removed.
- `tests/Feature/Subscription/SubscriptionListTest.php`: tests for the new tabs.
- Docs:
  - `docs/plan/SRS.md` (D-30…D-32);
  - `docs/plan/TICKETS.md` (SM-601…SM-603 ticked);
  - `docs/FEATURE.md` (C.13 Dashboard, tabs, routes, Gates, tests);
  - `docs/ARCHITECTURE.md`: §6 transactions are now Established, §9 lists all seven Gates, §15 adds Payments and Dashboard examples.

## 3. Relevant files

- `app/Providers/AppServiceProvider.php`: the `view-payment-totals` Gate.
- `app/Models/Payment.php`: `money()` for the database sums.
- `docs/payments/2026-12-09-feature-phase-4-payments.md`: the definition of the balance tab, which the total owed matches.

## 4. Calls and call workflow

`GET /dashboard` (`dashboard`, `web`, `auth`, `verified`) → `IndexDashboardRequest`. It sets no rules for Employees; for Admins, a bad range redirects to `dashboard` with errors. Then `DashboardController@index`:
- `DashboardService::counts()`, three queries:
  - subscriber count;
  - `select status, count(*) … where status in (pending_payment, active, frozen, expired) group by status`;
  - `countNearExpiry()`.
- If the user is an Admin, `paymentTotals()`, two queries:
  - `select method, count(*), sum(amount) from payments where status='confirmed' and paid_on between from and to group by method`;
  - `SubscriptionService::totalOwed()`: non-cancelled subscriptions left-joined to their confirmed sums; each counts `price − round(paid, 2)` when positive.
- Returns `view('dashboard')`.

The Subscriptions page is `GET subscriptions?view=pending_payment|active|frozen` → `SubscriptionService::paginate()`.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.13 Dashboard | New | Covered by the dashboard and AC-14 tests |
| C.11 Subscriptions | Three new tabs; `paginate()` restructured | Low: all tabs are tested |
| C.12 Payments | `void()` now takes the subscriber lock | Low: the void tests pass |
| C.4 User Accounts | `view-payment-totals` is now in use | Low: AC-15 tests |

## 6. Implementation guide

- **Queries:** every count is an aggregate query, so the dashboard runs a fixed number of queries: 3 for Employees, 5 for Admins, plus auth and session. The tests confirm this.
- **Shared rules:** near-expiry shares `whereNearExpiry()` with the default tab, and `totalOwed()` uses the same rounding condition as the balance tab. The tests check that `totalOwed()` equals the sum of that list.
- **Date range:** both days are included. The query uses `paid_on <= to` because `paid_on` is always midnight, and the dates are bound as Carbon values. The year bounds stop year 0 and year 9999 failing or matching nothing on some databases.
- **Admin-only totals:** an Employee gets no totals from the controller, so nothing reaches the view. The view checks again.
- **AC-15:** a guard test compares the routes that have `can:` middleware with the test's provider list, so a new Admin route without a test fails the suite.

## 7. Debugging guide

- `php artisan route:list --path=dashboard`
- Tinker:
  - `app(App\Services\DashboardService::class)->counts()`
  - `app(App\Services\DashboardService::class)->paymentTotals('2026-12-01', '2026-12-09')`
- Tests:
  - `vendor/bin/phpunit tests/Feature/Dashboard`
  - `vendor/bin/phpunit tests/Feature/Acceptance`
  - `vendor/bin/phpunit --filter=test_ac_15`

**Common symptoms**

| Symptom | Cause |
|---|---|
| Totals are 0.00 | Range outside the payment dates, or only voided payments in it |
| Redirect back to the dashboard with an error | One date only, `to` before `from`, a bad format or year |
| No money section | The user isn't an Admin |

## 8. User guide

The Arabic end-user guide is given in the chat at the end of the phase. In short:
1. Open "Dashboard" from the menu. Each number opens its list.
2. Admins choose from/to under "Payments" and press "Show".

## 9. Tasks / tickets

- [x] SM-601: dashboard (AC-14); Employees don't get the money totals.
- [x] SM-602: acceptance tests AC-1…AC-15. `vendor/bin/phpunit tests/Feature/Acceptance/AcceptanceCriteriaTest.php`: 31/31 passed.
- [x] SM-603: final security review (separate session): Needs Attention, 4 Low, no Critical/High/Medium. Each Low was handled:
  - the balance tab totals → D-32, kept open;
  - the void vs add/renew race → `void()` takes the subscriber lock;
  - locks untested on SQLite → still open (below);
  - no dashboard tests → now written.

  The docs are updated.
- [x] Code review (separate session): 4 Low. Each was handled:
  - the date range bounds → `<=` and year limits;
  - repeated `if/elseif` branches → a status-tab map;
  - a double Gate check in the view → kept on purpose (defense in depth);
  - an unused Arabic key → removed.
- [x] Tests: `vendor/bin/phpunit`, 540/540 passed, 2615 assertions. `vendor/bin/pint --test` and `npm run build` pass.
- [x] Browser check (scratch SQLite, Admin, Arabic, 1024 px and 375 px):
  - the cards link correctly;
  - the total owed (535.00) equals the sum of the balance tab;
  - the default range is Dec 1–9;
  - `to < from` and year 1999 show Arabic errors;
  - the three tabs list the right rows;
  - no horizontal overflow.
- [ ] **Before go-live:**
  - Set up PostgreSQL and run the suite and migrations on it.
  - Check concurrency: two payments at once, a double submit, add + renew, freeze + renew. Row locks have never been exercised on SQLite.
- [ ] 200 RPS load test (needs the owner's approval, a load tool and staging).
- [ ] Deployment steps (not decided; ask the owner).
