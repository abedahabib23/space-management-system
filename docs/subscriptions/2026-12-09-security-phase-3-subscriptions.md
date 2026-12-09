## Security Review Report — Phase 3: Subscriptions

**Date:** 2026-12-09
**Type:** read-only security review, following `.claude/skills/security-review/SKILL.md`. No application code was changed.
**Overall result:** **Needs Attention**: no Critical or High findings, 1 Medium (latent until Phase 4), 2 Low.

### 1. Scope

- **New files:**
  - `database/migrations/2026_12_08_000004_create_subscriptions_table.php`
  - `app/Enums/SubscriptionStatus.php`
  - `app/Models/Subscription.php`
  - `app/Services/SubscriptionService.php`
  - `app/Http/Controllers/SubscriptionController.php`
  - `app/Http/Requests/Subscription/{Store,Index,Cancel}SubscriptionRequest.php`
  - `app/Console/Commands/UpdateSubscriptionStatuses.php`
  - `resources/views/subscriptions/{index,create}.blade.php`
- **Modified for Phase 3:** `routes/web.php`, `routes/console.php`, `app/Models/{Plan,Subscriber}.php`, `app/Services/{Plan,Subscriber}Service.php`, `app/Http/Controllers/SubscriberController.php`, `resources/views/subscribers/show.blade.php`, `resources/views/layouts/navigation.blade.php`, `config/app.php` (timezone).
- **Auth context:** staff-only app with Breeze session auth and no registration. Roles are `admin` and `employee`. The `cancel-subscription` Gate is Admin-only (`app/Providers/AppServiceProvider.php:27`). `EnsureUserIsActive` is added to the whole `web` group (`bootstrap/app.php:18`).
- **Evidence used:**
  - reading the code and the diff;
  - `php artisan route:list --except-vendor --path=subscri -v`;
  - the Laravel vendor source (`SQLiteGrammar::compileLock`, `PostgresGrammar::compileLock`, `Js` flags).
  - No tests were run.

### 2. Findings

| Severity | Category | File | Location | Vulnerability | Risk | Recommendation |
|---|---|---|---|---|---|---|
| Medium (latent) | Authorization / business rule | `app/Enums/SubscriptionStatus.php`, `app/Services/SubscriptionService.php` | `blocking()` :36-39; `create()` :84-86; `activateDue()` :134-140 | The D-06 check ignores `scheduled` and doesn't compare dates. `activateDue()` activates scheduled subscriptions without checking for an active one. | Subscription S1 starts in 10 days and is paid, so it becomes `scheduled`. Staff add S2 starting today and pay it, so S2 is `active`. On S1's start date the nightly command activates S1, and the subscriber now has **two active subscriptions**, breaking BR-01 and AC-4. Nothing calls `markFullyPaid` yet, so this becomes reachable in Phase 4. | Block new subscriptions while one is `scheduled` too, or refuse a start date that overlaps a scheduled one. Keep any exception for Phase 5 renewal on its own path. |
| Low | Database access | `app/Services/SubscriptionService.php` | `create()` :60 | `lockForUpdate()` does nothing on SQLite (`compileLock` returns `''`). There, only SQLite's whole-database write lock stops a duplicate, and the losing request gets a 500 ("database is locked"), not a validation error. | Two simultaneous "Add subscription" requests on a SQLite install. `config/database.php:20` falls back to `sqlite` when `DB_CONNECTION` isn't set. | Production uses PostgreSQL, so no change is needed there. Don't treat SQLite tests as proof of race safety. Optional second safeguard: a PostgreSQL partial unique index on `subscriber_id` where `status` is pending_payment, active or frozen. |
| Low | Validation | `app/Http/Requests/Subscription/StoreSubscriptionRequest.php` | `rules()` :19 | `starts_on` has no upper limit. | A typo such as 2062 instead of 2026 creates a pending subscription decades ahead. Pending counts under D-06, so it blocks the subscriber until an Admin cancels it. | Add a `before_or_equal:` limit, for example today + 1 year. The owner needs to choose the number. |

### 3. Critical points verified (passed)

1. **Server-side authorization on every route** (`routes/web.php`):

   | Route | Middleware | Note |
   |---|---|---|
   | `GET subscriptions` | `auth` | Both roles |
   | `GET subscribers/{subscriber}/subscriptions/create` | `auth` | Both roles |
   | `POST subscribers/{subscriber}/subscriptions` | `auth` | Both roles |
   | `PATCH subscriptions/{subscription}/cancel` | `auth`, `can:cancel-subscription` | Admin only. Checked again in `CancelSubscriptionRequest::authorize()`. The button sits inside `@can`. |

   Route ids must be numbers (`Route::pattern('subscription', '[0-9]+')`).

2. **IDOR:**
   - `subscriber_id` comes from the route-bound subscriber, never from input.
   - A posted `plan_id` must exist and be active (`Rule::exists(...)->where('is_active', true)`), and is checked again inside the transaction (`Plan::active()->find()`).
   - Admin may cancel any subscription by id, which is correct because this staff-only app has no per-record ownership.
3. **Mass assignment:**
   - `$fillable` holds only `plan_id` and `starts_on`, and only `$request->validated()` reaches the service.
   - The service sets every column explicitly: price, duration and `max_freeze_days` are copied from the plan (BR-02), status is `PendingPayment`, and `created_by` is `Auth::id()`. The controller never passes a user id.
4. **Status changes:** status never comes from input. `transition()` uses a conditional `UPDATE … WHERE status IN (…)`, so a concurrent change can't be overwritten (BR-03).
5. **Concurrency on PostgreSQL (D-06):**
   - The subscriber row is locked with `SELECT … FOR UPDATE` inside `DB::transaction`.
   - Under PostgreSQL's default isolation level (READ COMMITTED), the second request waits for the lock. It then sees the first request's saved subscription and gets the D-06 validation error.
   - This holds as long as every path that creates a subscription takes the same lock; today `create()` is the only one.
6. **Dates (D-18, D-19):**
   - The timezone is `Asia/Jerusalem` (`config/app.php:87`).
   - "Today or later" is checked in the Form Request (`after_or_equal:today`) and again in the service (`$startsOn->lt(today())`).
   - The end date is start + duration − 1.
7. **CSRF:** `@csrf` is on both forms, and cancel uses `@method('PATCH')`. Nothing calls `validateCsrfTokens(except: …)`.
8. **XSS:**
   - All new output uses escaped `{{ }}`, including subscriber names, phones and plan names inside `<option>`.
   - `@js()` in `confirm()` uses `JSON_HEX_TAG|APOS|AMP|QUOT`, and its text is a fixed translation string.
9. **SQL injection:** there's no raw SQL. `view` is limited to `near_expiry` and `expired` by `Rule::in`.
10. **Scheduled command:** `subscriptions:update-statuses` takes no input and only runs fixed updates with bound values. It runs daily at 00:05 with `withoutOverlapping()`.
11. **Error messages:** validation messages leak no internal details.

### 4. Not verified

- No PHPUnit run as part of this review, and no run against a real PostgreSQL database. The lock behavior is reasoned from the code and the Laravel grammar.
- A localized review can't show the whole app is secure.

### 5. Out of scope, noted

- `expireEnded()` only expires `active` subscriptions, so `frozen` ones never expire. That belongs to the Phase 4 freeze design.
- The flash messages in `SubscriptionController` are untranslated English strings (`'Subscription Created Successfully'`). That's a code-quality issue, not a security one.

### 6. Next steps

- [ ] Fix or explicitly accept the Medium D-06 `scheduled` gap before Phase 4 adds `markFullyPaid` to a route.
- [ ] The owner chooses an upper limit for `starts_on`.
- [ ] Optional: a PostgreSQL partial unique index as a second safeguard for D-06.
