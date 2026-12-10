# Remove the hours bundle feature

## 1. Description

**Requested:** the owner clarified that by "hours" they meant plans whose **duration is counted in hours**, for example a 2-hour plan with its own price, not counted in days. The "hours bundle" built earlier (a number of hours included in a day-based plan, with staff recording the time used) is not what they wanted. They asked for it to be removed from the code, the docs and everything related.

**Delivered:** the hours bundle is removed from the code, routes, Gates, views, seeders, tests, translations and the living docs. A new migration drops its table and columns.

**Not built yet:** plans with an hourly duration. Their rules are still to be decided.

**Status:** Completed.

## 2. Edited files

**Deleted**
- `app/Http/Controllers/SubscriptionUsageController.php`
- `app/Http/Requests/SubscriptionUsage/{Store,Delete}SubscriptionUsageRequest.php`
- `app/Models/SubscriptionUsage.php`
- `app/Services/SubscriptionUsageService.php`
- `database/factories/SubscriptionUsageFactory.php`
- `database/seeders/SubscriptionUsageSeeder.php`
- `resources/views/subscribers/partials/hours-usage.blade.php`
- `resources/views/components/duration.blade.php`
- tests:
  - `tests/Feature/Database/SubscriptionUsagesTableTest.php`
  - `tests/Feature/Subscription/{RecordSubscriptionUsage,DeleteSubscriptionUsage,SubscriberHoursPage}Test.php`
  - `tests/Unit/Subscription/SubscriptionRemainingMinutesTest.php`
- `docs/subscriptions/2026-12-09-feature-hours-bundle.md`

**Created**
- `database/migrations/2026_12_09_000007_remove_hours_bundles.php`: drops `subscription_usages`, `subscriptions.included_minutes_snapshot` and `plans.included_hours`. Its `down()` recreates them.

**Modified**
- Models and services:
  - `app/Models/Plan.php`: `included_hours` removed, along with `isHourBundle()`.
  - `app/Models/Subscription.php`: the snapshot cast and `isHourBundle()`, `remainingMinutes()`, `canRecordUsage()`, `lastUsageDate()` and `usages()` removed.
  - `app/Services/PlanService.php`, `SubscriberService.php`, `SubscriptionService.php`: the hours columns, the usage aggregate and the snapshot copy removed.
- Requests, controllers and routes:
  - `app/Http/Requests/Plan/{Store,Update}PlanRequest.php`: the `included_hours` rule removed.
  - `app/Http/Controllers/SubscriberController.php`: the hours bundle panel removed.
  - `app/Providers/AppServiceProvider.php`: the `delete-usage` Gate removed, leaving six Gates.
  - `routes/web.php`: the `usage` pattern and the two usage routes removed.
- Views:
  - `resources/views/plans/{index,show}.blade.php`, `plans/partials/fields.blade.php`, `subscriptions/create.blade.php`: the hours field and labels removed.
  - `resources/views/subscribers/show.blade.php`: the "Hours left" column and the hours panel removed.
- Factories and seeders:
  - `database/factories/{Plan,Subscription}Factory.php`: the `hourBundle()` states removed.
  - `database/seeders/{Plan,Subscription,Payment,SubscriptionFreeze,Database}Seeder.php`: the hours bundle plan and subscriptions removed. Subscribers 10–11 now have dedicated desks.
- Translations:
  - `lang/ar.json`: 26 hours-only strings removed.
  - `lang/ar/validation.php`: 5 field names removed.
- Tests:
  - `tests/Feature/Acceptance/AcceptanceCriteriaTest.php`: the `usages.destroy` AC-15 case removed.
  - `tests/Feature/Plan/PlanManagementTest.php`, `Subscription/{CreateSubscription,RenewSubscription}Test.php`, `NumericRouteIdsTest.php`, `Database/{Plans,Subscriptions}TableTest.php`, `Database/DemoSeederTest.php`: the hours cases removed. `SubscriptionsTableTest` gains a check that the columns and table are gone.
- Docs:
  - `docs/FEATURE.md`, `docs/ARCHITECTURE.md`: hours text removed; the Gates are now six.
  - `docs/GOTCHAS.md` (GOTCHA-004): now uses the payments example.
  - `docs/plan/TICKETS.md`: SM-306 and SM-307 removed.
  - `docs/plan/SRS.md`: D-20 marked **Withdrawn**, with the clarification.
  - The demo seeder and phase 4 and phase 5 reports: the hours lines removed.

## 3. Relevant files

The three old migrations (`2026_12_09_000001`…`000003`) stay. They already ran on PostgreSQL and were committed, and old migrations are never edited, so the new migration undoes them.

## 4. Calls and call workflow

There is no new path to describe. These routes were removed:
- `POST subscriptions/{subscription}/usages` (`subscriptions.usages.store`);
- `DELETE usages/{usage}` (`usages.destroy`, `can:delete-usage`).

`php artisan route:list` shows no usage routes.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.9 Plans | No "Hours included" field | Low: plan tests pass |
| C.11 Subscriptions, subscriber page | No hours column or panel | Low: page tests and N+1 tests pass |
| C.4 Gates | `delete-usage` removed | Low: the AC-15 guard test was updated and passes |
| Demo seeders | 5 plans; no hours data | Low: `DemoSeederTest` passes |

## 6. Implementation guide

- **Clean removal:** nothing hours-related is left in `app`, `routes`, `resources`, `database/factories`, `database/seeders` or `tests`, apart from the migration and the test that checks the removal.
- **SRS history:** D-20 is kept as Withdrawn rather than deleted, so its number isn't reused and the history stays clear.
- **Next step:** the owner's real need, plans with an hourly duration, needs a design. For example:
  - a plan duration unit (days or hours);
  - subscriptions with a start and end time rather than whole days;
  - how expiry, freezing, renewal and the 7-day list apply to them.

  To be decided with the owner.

## 7. Debugging guide

- If an old database still has the hours columns, run `php artisan migrate`. Migration `000007` drops them.
- Tests: `vendor/bin/phpunit tests/Feature/Database/SubscriptionsTableTest.php --filter=removed_hours`

## 8. User guide

Plans no longer have an "Hours included" field. Subscriber pages no longer show "Hours left" or the hours used panel. Nothing else changed for users.

## 9. Tasks / tickets

- [x] Code, routes, Gate, views, seeders, translations and docs cleaned.
- [x] Migration `2026_12_09_000007_remove_hours_bundles` ran on the local PostgreSQL database (batch 3). The table and columns are gone (checked).
- [x] Tests: `vendor/bin/phpunit` 496/496, 2646 assertions. That's 59 fewer, because the hours tests were deleted. `vendor/bin/pint --test` passes and `npm run build` succeeds.
- [ ] Design and build hourly-duration plans (owner to decide the rules).
