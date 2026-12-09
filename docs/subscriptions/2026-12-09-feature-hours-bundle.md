# Hours bundle subscriptions

## 1. Description

**Requested (2026-12-09):** "add to the plan the hour subscription". The owner chose these rules (recorded as D-20 in `docs/plan/SRS.md` §9):
- **Bundle type:** a plan can be an **hours bundle**: N hours to use within the plan's duration.
- **How usage is recorded:** staff enter the time used.
- **Unit:** minutes.
- **When the hours run out:** the subscription stays active until its end date.
- **Corrections:** only the Admin deletes a wrong entry.
- **Timing:** built now, before Phase 4.

**Delivered:**
- **Plans:**
  - Plans have an optional "Hours included" field. Empty means a normal day plan with unlimited access.
  - A new subscription copies the hours, stored as minutes.
- **Subscriber page:**
  - The subscriptions table shows "Hours left".
  - An "Hours usage" panel shows the balance, a form to record time (date, hours, minutes) and the list of entries.
  - The Admin can delete an entry, and its time returns to the balance.

**Status:** Completed with warnings. The row lock is unproven because SQLite ignores `lockForUpdate`. Nothing was run on PostgreSQL. There is no load test.

## 2. Edited files

**Created**
- `database/migrations/2026_12_09_000001_add_included_hours_to_plans_and_subscriptions.php`: adds `plans.included_hours` (nullable smallint) and `subscriptions.included_minutes_snapshot` (nullable int).
- `database/migrations/2026_12_09_000002_create_subscription_usages_table.php`: the usage table.
- `app/Models/SubscriptionUsage.php`: nothing mass-assignable; relations `subscription()` and `creator()`.
- `database/factories/SubscriptionUsageFactory.php`.
- `app/Services/SubscriptionUsageService.php`: `currentBundle()`, `record()` (locks the row) and `delete()` (returns the subscriber id).
- `app/Http/Requests/SubscriptionUsage/StoreSubscriptionUsageRequest.php`: validates `used_on`, `hours` 0–999 and `minutes` 0–59; an `after()` hook refuses a total of 0.
- `app/Http/Requests/SubscriptionUsage/DeleteSubscriptionUsageRequest.php`: checks `delete-usage`.
- `app/Http/Controllers/SubscriptionUsageController.php`: `store` and `destroy`.
- `resources/views/subscribers/partials/hours-usage.blade.php`: the usage panel.
- `resources/views/components/duration.blade.php`: shows minutes as "2 h 30 min" (Arabic "2 س 30 د").
- Tests:
  - `tests/Feature/Subscription/{RecordSubscriptionUsage,DeleteSubscriptionUsage,SubscriberHoursPage}Test.php`;
  - `tests/Feature/Database/SubscriptionUsagesTableTest.php`;
  - `tests/Unit/Subscription/SubscriptionRemainingMinutesTest.php`.

**Modified**
- `app/Models/Plan.php`: `included_hours` added to fillable and casts; `isHourBundle()`.
- `app/Models/Subscription.php`: cast; `isHourBundle()`, `remainingMinutes()`, `canRecordUsage()`, `lastUsageDate()`, `usages()`.
- `app/Http/Requests/Plan/{Store,Update}PlanRequest.php`: `included_hours` nullable integer 1–9999.
- `app/Services/PlanService.php`: selects `included_hours`.
- `app/Services/SubscriptionService.php`: copies hours × 60 on create.
- `app/Services/SubscriberService.php`: `find()` adds `withSum('usages', 'minutes')`.
- `app/Http/Controllers/SubscriberController.php`: services injected through the constructor; `show` passes `$hourBundle`.
- `app/Providers/AppServiceProvider.php`: `delete-usage` Gate (Admin).
- `routes/web.php`: `Route::pattern('usage')` and 2 routes.
- `database/factories/{Plan,Subscription}Factory.php`: `hourBundle()` states.
- Views:
  - `plans/partials/fields.blade.php`: the field;
  - `plans/{index,show}.blade.php`: hours shown;
  - `subscriptions/create.blade.php`: hours in the plan option;
  - `subscribers/show.blade.php`: the "Hours left" column and the panel.
- `lang/ar.json` and `lang/ar/validation.php`: Arabic strings and field names.
- Tests:
  - `tests/Feature/Plan/PlanManagementTest.php`;
  - `tests/Feature/Subscription/CreateSubscriptionTest.php`;
  - `tests/Feature/NumericRouteIdsTest.php`;
  - `tests/Feature/Database/{Plans,Subscriptions}TableTest.php`.
- Docs:
  - `docs/plan/SRS.md` (D-20);
  - `docs/plan/TICKETS.md` (SM-306, SM-307);
  - `docs/FEATURE.md` (C.9, C.11, tables, routes, Gates);
  - `docs/GOTCHAS.md` (GOTCHA-004).

## 3. Relevant files

- `app/Enums/SubscriptionStatus.php`: recording requires `Active`; the panel appears only for "current" statuses (`isCurrent()`).
- `docs/subscriptions/2026-12-09-feature-phase-3-subscriptions.md`: the Phase 3 base this extends (D-06: one current subscription per subscriber).
- `bootstrap/app.php`: `EnsureUserIsActive` on the `web` group.

## 4. Calls and call workflow

| Method | URI | Name | Middleware |
|---|---|---|---|
| POST | `subscriptions/{subscription}/usages` | `subscriptions.usages.store` | `web`, `auth` |
| DELETE | `usages/{usage}` | `usages.destroy` | `web`, `auth`, `can:delete-usage` |

```mermaid
sequenceDiagram
    participant U as Staff
    participant FR as StoreSubscriptionUsageRequest
    participant C as SubscriptionUsageController@store
    participant S as SubscriptionUsageService::record
    participant DB as DB
    U->>FR: POST used_on, hours, minutes
    FR->>FR: formats and ranges; total > 0 (after())
    FR->>C: validated()
    C->>S: record(subscription, data, user id)
    S->>DB: BEGIN; SELECT subscription FOR UPDATE
    S->>DB: hours bundle? Active? start <= date <= min(today, ends_on)?
    S->>DB: SUM(minutes) -> minutes <= remaining?
    S->>DB: INSERT subscription_usages; COMMIT
    C-->>U: redirect subscribers.show + "Hours Recorded Successfully"
```

- **Delete:** `DELETE usages/{id}` → `can:delete-usage` → `DeleteSubscriptionUsageRequest` → `SubscriptionUsageService::delete()` → redirect to the subscriber page with "Hours Entry Deleted Successfully".
- **Subscriber page:**
  - `SubscriberService::find()` loads the subscriptions with `withSum` in one query.
  - `currentBundle()` loads the usage rows and their creators in 2 queries.
  - The query count doesn't grow with more usages or more subscriptions; a test checks this.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.9 Plans | New optional field on the form, list and page | Low: plan tests updated; empty keeps the old behaviour |
| C.11 Subscriptions | Snapshot of the hours; usage recording and deleting | Low: 341/341 tests pass |
| C.8 Subscribers | New column and panel on the show page | Low: N+1 test guards the page |
| C.4 User accounts | New Admin Gate `delete-usage` | Low |
| C.10 Interface language | New Arabic strings | Low: Arabic check in tests and in the browser |

## 6. Implementation guide

- **Snapshot (BR-02 style):**
  - A subscription copies `included_hours × 60` into `included_minutes_snapshot`, so later plan edits don't change it.
  - A null snapshot means a day plan.
- **Minutes everywhere:**
  - Entries and balances are integers in minutes.
  - The plan is sold in whole hours.
  - The form takes hours + minutes (0–59).
  - `<x-duration>` formats minutes for display.
- **Where each rule lives:**
  - Input-only rules are in the Form Request: formats, ranges, and a total above 0.
  - Rules that need the locked row are in `record()`:
    - the subscription is an hours bundle and Active;
    - the subscriber is active (owner decision, 2026-12-09);
    - the date is between `starts_on` and today, and not after `ends_on`;
    - the time is no more than the remaining minutes.
  - `record()` runs in a transaction after `lockForUpdate` on the subscription. On PostgreSQL, two simultaneous entries are serialized and the second sees the first in its `SUM`.
  - `Subscription::canRecordUsage()` drives the view and mirrors the same rules.
- **Used up:** the status stays Active, and the form is replaced by a note. D-06 still blocks a new subscription until it ends or is cancelled.
- **Delete:**
  - Admin only. A soft delete: `deleted_at` and `deleted_by` are kept as an audit trail, and Eloquent's soft-delete scope keeps the entry out of the balance, the list and route binding.
  - It needs no lock, because deleting can only increase the balance.
- **Aggregate:** `remainingMinutes()` uses the `withSum` aggregate when it is loaded. That aggregate is NULL when there are no rows (GOTCHA-004).
- **Extending:** Phase 5 freeze doesn't touch hours, because recording simply needs Active. To show the audit trail, query `SubscriptionUsage::onlyTrashed()` with `deleted_by`.

## 7. Debugging guide

- `php artisan route:list --path=usage` shows the 2 routes; `usages.destroy` sits behind `can:delete-usage`.
- Tinker checks:
  - `App\Models\Subscription::find($id)->remainingMinutes()`
  - `->canRecordUsage()`
  - `App\Models\SubscriptionUsage::where('subscription_id', $id)->sum('minutes')`
- Tests:

  ```bash
  vendor/bin/phpunit tests/Feature/Subscription/RecordSubscriptionUsageTest.php tests/Feature/Subscription/DeleteSubscriptionUsageTest.php tests/Feature/Subscription/SubscriberHoursPageTest.php tests/Unit/Subscription/SubscriptionRemainingMinutesTest.php
  ```

- Common errors:

| Message or symptom | Cause |
|---|---|
| "That is more than the time left…" | The balance is too small |
| "Hours can be recorded only on an active subscription." | The subscription is pending, scheduled, frozen, expired or cancelled |
| "Hours can't be recorded for an inactive subscriber." | The subscriber was deactivated |
| "The date must be within the subscription…" | The date is before the start, in the future, or after the end |
| "Enter the time used." | Hours and minutes are both 0 |
| 403 on delete | The user isn't an Admin |
| Extra queries on the subscriber page | See GOTCHA-004 |

## 8. User guide

The Arabic end-user guide is in the chat reply. In brief:
1. The Admin sets "Hours included" on a plan.
2. A subscription to that plan shows "Hours left".
3. Once the subscription is active, staff record each visit's time in the "Hours usage" panel.
4. The Admin can delete a wrong entry.

## 9. Tasks / tickets

- [x] SM-306: hours-bundle plans and the snapshot.
- [x] SM-307: record and delete hours used.
- [x] Code review (separate session), 1 Medium and 6 Low, all fixed:
  - the N+1 from the NULL `withSum`;
  - the controller query moved to the service;
  - the total > 0 check moved to the Form Request;
  - `canRecordUsage()` instead of Blade logic;
  - the date `max` capped at the end date;
  - constructor injection;
  - the factory docblock.
- [x] Security review (separate session): Secure, 1 Low.
- [x] Tests: full suite `vendor/bin/phpunit` 341/341 passed (1399 assertions). `vendor/bin/pint --test` and `npm run build` pass.
- [x] Browser check (scratch SQLite, Admin, 800px, Arabic):
  - the panel and balance show;
  - recording the exact remainder hides the form;
  - one more minute is refused with the Arabic error;
  - deleting restores the balance;
  - the plan form field and the plan page show correctly.
- [x] Security Low, owner approved 2026-12-09: deletes are soft deletes with `deleted_by` (migration `2026_12_09_000003_add_soft_deletes_to_subscription_usages_table.php`, `SubscriptionUsage` uses `SoftDeletes`, `SubscriptionUsageService::delete()` saves `deleted_by` and deletes in one transaction). Deleted entries stop counting and listing; deleting again returns 404. Tests updated. Full suite: 343/343 passed.
- [ ] Deleted entries are kept but not shown anywhere in the interface (database only). Add an Admin view if needed.
- [x] Owner decision (2026-12-09): recording is refused for a deactivated subscriber. The check is in `SubscriptionUsageService::record()` and `Subscription::canRecordUsage()`, and the panel shows the reason. Test: `test_inactive_subscriber_is_refused`; related tests 187/187 passed.
- [ ] Not verified: the row lock on PostgreSQL, and two simultaneous entries.
- [ ] Not checked in the browser: the Employee view. Tests cover it: no Delete button, and a 403.
