# Phase 3 — Subscriptions

## 1. Description

**Requested:** Phase 3 of `docs/plan/ROADMAP.md` (tickets SM-301…SM-305): subscriptions of a subscriber to a plan, the status lifecycle, the near-expiry and expired lists, a daily status command and Admin cancel. Resumed on 2026-12-09 after the pipeline was stopped on 2026-12-08 at the end of the coding stage. The code and security reviews ran in their own read-only sessions at the user's request.

**Delivered:**
- Staff add a subscription from the subscriber page: an active plan and a start date. The server copies the plan's price, duration and freeze allowance, computes the end date, and sets `pending_payment`.
- A subscriber can't have two current subscriptions (D-06).
- Two lists: ending within 7 days, and expired.
- Admin-only cancel.
- `subscriptions:update-statuses` runs daily at 00:05 (Asia/Jerusalem).
- Every new string is in Arabic and English.

**Owner decisions applied** (SRS §9): D-06, D-15, D-18, D-19. D-06 was widened on 2026-12-09 to also block on `scheduled`, after the code review reproduced two active subscriptions without it (see §6).

**Status:** Completed with warnings. Not run on PostgreSQL; the concurrency of `create()` is unproven (SQLite ignores `lockForUpdate`); no load test.

## 2. Edited files

**Created**
- `database/migrations/2026_12_08_000004_create_subscriptions_table.php`: the `subscriptions` table, with FKs, snapshots, dates, a `status` enum and two indexes. It was edited after the review (`string` → `enum`); it had never run anywhere.
- `app/Enums/SubscriptionStatus.php`: the six statuses, `label()`, `isCancellable()`, `isCurrent()` and `blocking()`.
- `app/Models/Subscription.php`: casts and the `subscriber()` / `plan()` relations. Nothing is mass-assignable.
- `database/factories/SubscriptionFactory.php`: one state per status.
- `app/Services/SubscriptionService.php`: `paginate`, `create`, `canCreateFor`, `markFullyPaid`, `cancel`, `activateDue`, `expireEnded` and `updateStatuses`.
- `app/Http/Controllers/SubscriptionController.php`: `index`, `create`, `store` and `cancel`.
- `app/Http/Requests/Subscription/{Store,Index,Cancel}SubscriptionRequest.php`.
- `app/Console/Commands/UpdateSubscriptionStatuses.php`.
- `resources/views/subscriptions/{index,create}.blade.php`.
- Tests:
  - `tests/Unit/Subscription/SubscriptionTransitionsTest.php`;
  - `tests/Feature/Subscription/{CreateSubscription,CancelSubscription,SubscriptionList,UpdateSubscriptionStatusesCommand}Test.php`;
  - `tests/Feature/Database/SubscriptionsTableTest.php`.
- `docs/subscriptions/2026-12-09-security-phase-3-subscriptions.md`: the security review's own report.

**Modified**
- `routes/web.php`: `Route::pattern('subscription')`, the auth group (index, nested create/store) and the `can:cancel-subscription` group.
- `routes/console.php`: the daily schedule.
- `config/app.php`: `timezone` set to `Asia/Jerusalem`.
- `app/Models/Plan.php` (`scopeActive`) and `app/Models/Subscriber.php` (`subscriptions()`).
- `app/Services/PlanService.php` (`activeOptions()`) and `app/Services/SubscriberService.php` (`find()` eager-loads subscriptions with their plan).
- `app/Http/Controllers/SubscriberController.php`: `show` passes `$canAddSubscription` from the service.
- `resources/views/subscribers/show.blade.php`: the current and past subscriptions section, the Add button and the Admin Cancel button.
- `resources/views/layouts/navigation.blade.php`: the "Subscriptions" link. The menu now collapses below `lg` (1024px) instead of `sm`, because six items in Arabic overflowed at 800px.
- `lang/ar.json` and `lang/ar/validation.php`: the Arabic strings and the field names `plan_id`, `starts_on`, `subscription` and `view`.
- `tests/Feature/NumericRouteIdsTest.php`: 3 more 404 cases.
- Docs:
  - `docs/plan/SRS.md`: D-06 (with scheduled), D-15, D-18 and D-19.
  - `docs/plan/TICKETS.md`: SM-301…SM-305 ticked; the SM-302 text updated.
  - `docs/FEATURE.md`: the new C.11 section, plus the inventory, database and routes.

## 3. Relevant files

- `app/Providers/AppServiceProvider.php`: the `cancel-subscription` Gate (Admin only), defined in Phase 0.
- `bootstrap/app.php`: `SetLocale` and `EnsureUserIsActive` on the `web` group.
- `resources/views/layouts/app.blade.php`: translates `session('success')` flash keys.
- `docs/plan/SRS.md` FR-03 (state diagram) and `docs/ARCHITECTURE.md` (layers, §8 Blade/RTL, §10 migrations).

## 4. Calls and call workflow

| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `subscriptions` | `subscriptions.index` | `web`, `auth` |
| GET | `subscribers/{subscriber}/subscriptions/create` | `subscribers.subscriptions.create` | `web`, `auth` |
| POST | `subscribers/{subscriber}/subscriptions` | `subscribers.subscriptions.store` | `web`, `auth` |
| PATCH | `subscriptions/{subscription}/cancel` | `subscriptions.cancel` | `web`, `auth`, `can:cancel-subscription` |

```mermaid
sequenceDiagram
    participant U as Staff
    participant R as Route (auth)
    participant FR as StoreSubscriptionRequest
    participant C as SubscriptionController@store
    participant S as SubscriptionService::create
    participant DB as DB
    U->>R: POST /subscribers/{id}/subscriptions (plan_id, starts_on)
    R->>FR: plan_id exists+active, starts_on Y-m-d >= today
    FR->>C: validated()
    C->>S: create(subscriber, data, auth id)
    S->>DB: BEGIN; SELECT subscriber FOR UPDATE
    S->>DB: active subscriber? active plan? start >= today? no current subscription?
    S->>DB: INSERT subscription (snapshots, ends_on, pending_payment, created_by)
    S->>DB: COMMIT
    C-->>U: redirect subscribers.show + "Subscription Created Successfully"
```

- **Cancel:** `PATCH subscriptions/{id}/cancel` → `can:cancel-subscription` → `CancelSubscriptionRequest` (re-checks the Gate) → `SubscriptionService::cancel()`. That runs `UPDATE … SET status='cancelled' WHERE id=? AND status IN (pending_payment, scheduled, active, frozen)`; zero rows changed means a `ValidationException`. It then redirects to `subscribers.show` with "Subscription Cancelled Successfully".
- **Daily:** the scheduler runs `subscriptions:update-statuses` at 00:05. `activateDue()` runs `UPDATE scheduled → active WHERE starts_on <= today`, then `expireEnded()` runs `UPDATE active → expired WHERE ends_on < today`. It prints "Activated N, expired M."
- **Subscriber page:** `SubscriberService::find()` eager-loads subscriptions and their plan in one extra query, and `SubscriptionService::canCreateFor()` adds one `exists` query.

## 5. Affected features

| Feature (`docs/FEATURE.md`) | Effect | Regression risk |
|---|---|---|
| C.11 Subscriptions | New | Covered by 59 new tests |
| C.8 Subscribers | The show page gains the subscriptions section and the Add button | Low: Subscriber tests pass |
| C.9 Plans | `scopeActive`, `activeOptions()`; subscriptions copy plan values | Low: plan edits don't touch existing subscriptions (AC-3 test) |
| C.4 User accounts | The `cancel-subscription` Gate is now in use | Low |
| C.10 Interface language | New Arabic keys; the nav collapses below 1024px | Low: checked in the browser in Arabic and English |
| Navigation (shared) | The breakpoint moved from `sm` to `lg` | Low: tablets now get the menu button |

## 6. Implementation guide

- **Snapshots:** the plan's price, duration and freeze allowance are copied when the subscription is created (BR-02), so later plan edits never change it. Price is `decimal(10,2)` with a `decimal:2` cast, never a float.
- **Dates (D-18, D-19):** `ends_on = starts_on + duration − 1`, and a subscription expires when `ends_on < today`. The app timezone is `Asia/Jerusalem`, so "today" is local. The start date is checked in the Form Request and again in the service.
- **One current subscription (D-06):** `SubscriptionStatus::blocking()` lists pending_payment, scheduled, active and frozen. `scheduled` was added after the code review: without it, a paid future subscription plus a new one starting today would both be active on the future start date (BR-01). Renewal (Phase 5) needs its own path that is allowed to create the next subscription. `create()` locks the subscriber row (`lockForUpdate`) inside a transaction before checking. On PostgreSQL this serializes concurrent requests for the same subscriber. On SQLite it is a no-op, and SQLite's database-wide write lock applies instead.
- **Transitions:** each transition is a conditional `UPDATE … WHERE status IN (allowed)`. If no row changes, a `ValidationException` is thrown, so a stale model can't overwrite a newer status. Nothing outside the service writes `status`.
- **No business logic in Blade:** the controller passes `canCreateFor()` to the view, and the current/past split uses `SubscriptionStatus::isCurrent()`.
- **Opening the create form for a blocked or inactive subscriber** redirects to the subscriber page with the error instead of showing a form that would be refused.
- **Extending:**
  - Phase 4 calls `markFullyPaid()` when the balance reaches zero.
  - Phase 5 adds freeze and unfreeze transitions and renewal through `previous_subscription_id`.
  - Expiry of `frozen` subscriptions is not handled; `expireEnded()` only looks at `active`. It belongs to the Phase 5 freeze rules.

## 7. Debugging guide

- `php artisan route:list --path=subscri` should show the 4 routes, with cancel behind `can:cancel-subscription`.
- `php artisan schedule:list` should show `subscriptions:update-statuses` at `5 0 * * *`. Statuses only change on their own if the scheduler runs (cron `php artisan schedule:run` every minute, or `php artisan schedule:work`).
- Run the command by hand with `php artisan subscriptions:update-statuses`. Running it twice is safe.
- Tinker: `App\Models\Subscription::where('subscriber_id', $id)->get(['status','starts_on','ends_on'])`; `app(App\Services\SubscriptionService::class)->canCreateFor(App\Models\Subscriber::find($id))`.
- Tests:
  - `vendor/bin/phpunit tests/Feature/Subscription tests/Unit/Subscription tests/Feature/Database/SubscriptionsTableTest.php`
  - `vendor/bin/phpunit --filter=CreateSubscriptionTest`
- Common errors:

| Error | Cause |
|---|---|
| "This subscriber already has a current subscription…" | D-06: an open subscription exists |
| "The plan_id is invalid" / "اختر خطة فعّالة" | The plan was deactivated |
| Dates off by one day | Check `config('app.timezone')` |
| 403 on cancel | The user isn't an Admin |
| 404 on `/subscriptions/abc/cancel` | Ids must be numbers |
| "database is locked" 500 on SQLite under concurrent creates | Expected on SQLite (see §6); use PostgreSQL |

## 8. User guide

The Arabic end-user guide is given in the chat at the end of each phase. In brief:
- **Add:** Subscribers → open a subscriber → "Add subscription" → pick a plan and a start date (today or later) → "Add subscription". It starts as "Awaiting payment".
- **Lists:** "Subscriptions" in the top menu, with the tabs "Ending within 7 days" and "Expired". Both roles can open it.
- **Cancel:** Admin only, using the "Cancel subscription" button on the subscriber page, after a confirmation.
- Expected messages: "Subscription Created Successfully" and "Subscription Cancelled Successfully", or the D-06 error.

## 9. Tasks / tickets

- [x] SM-301 table, enum and transitions (unit test per transition, plus refused cases)
- [x] SM-302 create (AC-1, AC-3, AC-4)
- [x] SM-303 subscriber page and lists (boundaries −1/0/7/8, no N+1)
- [x] SM-304 daily command (AC-9, idempotent)
- [x] SM-305 Admin cancel (Employee 403, cancelled is final)
- [x] Code review (separate session): all findings fixed: 1 High (scheduled blocks), 2 Medium (Blade logic moved to the service, `enum` status column) and 5 Low (empty `$fillable`, unused relations removed, a single `near_expiry` default, the "7 days" labels built from `NEAR_EXPIRY_DAYS` with `trans_choice`, the create form redirect).
- [x] Security review (separate session): Medium (scheduled) fixed with the High above.
- [x] Tests: 59 new plus 3 cases. Full suite `vendor/bin/phpunit`: 285/285 passed (1155 assertions). `vendor/bin/pint --test` passes. `npm run build` passes.
- [x] Browser check (scratch SQLite, Admin, 800px, Arabic and English): the lists, create, the blocked create redirect with the Arabic error, and cancel.
- [ ] Security Low (deferred, owner decision): no upper limit on `starts_on`. A typo year (e.g. 2062) creates a far-future pending subscription that blocks the subscriber until an Admin cancels it. Suggested limit: today + 1 year.
- [ ] Security Low: run on PostgreSQL and test concurrent creates. Optional partial unique index on `subscriber_id` for current statuses.
- [ ] Phase 5: expiry of `frozen` subscriptions past `ends_on`; the renewal path that is allowed past D-06.
- [ ] No 200 RPS load test (needs approval and staging).
- [ ] The Employee view wasn't checked in the browser (covered by tests: no Cancel button, 403).
