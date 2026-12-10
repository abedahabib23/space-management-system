# Hourly-duration plans

## 1. Description

**Requested:** the owner clarified that "hours" means plans whose duration is counted in hours, for example a 2-hour plan with its own price. The earlier hours-bundle feature was removed first (`docs/subscriptions/2026-12-09-change-remove-hours-bundle.md`); this task builds the real requirement.

**Delivered:**
- A plan is counted in days (unchanged) or in hours (1–12).
- Hourly subscriptions have a date, a start time and an end time, and they use the existing payment flow.
- Status updates now run every 5 minutes.
- Hourly subscriptions can sit next to a day-based one but can't overlap each other.
- They can't be frozen or renewed.

**Owner decisions** (SRS §9):

| Decision | Rule |
|---|---|
| D-33 | A plan's duration unit is days or hours; an hourly plan is 1–12 hours, never crosses midnight and has no freeze days |
| D-34 | Staff pick the date and start time; end = start + the plan's hours; the payment flow is unchanged; expires automatically |
| D-35 | Hourly subscriptions don't count for D-06; no overlap per subscriber |
| D-36 | No freeze or renewal |
| D-37 | The unit is fixed once a plan has subscriptions. Applied from the code review; the owner is asked to confirm it |

**How it was built:**
- **Plan and code:** `development-leader`, plan → code → self-checks.
- **Reviews:** code and security reviews ran in separate sessions.
- **Fixes:** made in the main session.
- **Tests:** written by `test-engineer`.

**Status:** Completed with warnings. Nothing has been verified on PostgreSQL beyond the migration, and production needs the scheduler cron.

## 2. Edited files

**New**
- `database/migrations/2026_12_09_000008_add_hourly_duration_to_plans_and_subscriptions.php`:
  - `plans.duration_unit` and `plans.duration_hours`;
  - `subscriptions.duration_unit_snapshot`, `duration_hours_snapshot`, `starts_at`, `ends_at`;
  - two indexes on `(status, starts_at/ends_at)`.
- `app/Enums/PlanDurationUnit.php`
- Tests:
  - `tests/Feature/Subscription/HourlySubscriptionTest.php`
  - `tests/Unit/Plan/PlanDurationLabelTest.php`
  - `tests/Unit/Subscription/SubscriptionTimeRangeTest.php`

**Modified**
- Models:
  - `app/Models/Plan.php`: `isHourly()`, `durationLabel()`, `hasSubscriptions()`.
  - `app/Models/Subscription.php`: `isHourly()`, `timeRange()`.
- Requests:
  - `app/Http/Requests/Plan/{Store,Update}PlanRequest.php`: rules for each unit; D-37 on update.
  - `app/Http/Requests/Subscription/StoreSubscriptionRequest.php`: `start_time`; only a real integer `plan_id` reaches the query.
- Services:
  - `app/Services/PlanService.php`: `withDurationRules()` and `activeOptions()`.
  - `app/Services/SubscriptionService.php`:
    - `hourlyStart()`, including the overlap check and the clock-change check;
    - the hourly path in `create()`, `startPeriod()` and `markFullyPaid()`;
    - `activateDue()` and `expireEnded()` split by unit;
    - D-06 limited to day-based subscriptions.
  - `SubscriberService`, `FreezeService`, `RenewalService`: the D-36 guards; hourly subscriptions are left out of the freeze and renewal options.
- Controllers and schedule:
  - `app/Http/Controllers/SubscriptionController.php`: offers only hourly plans while a day-based subscription is current.
  - `app/Http/Controllers/PlanController.php`: passes `unitLocked`.
  - `routes/console.php`: the status command runs every 5 minutes.
- Views:
  - `plans/partials/fields.blade.php`, `plans/{index,show,edit}.blade.php`;
  - `subscriptions/{create,index}.blade.php`;
  - `subscribers/show.blade.php`, `subscribers/partials/{payments,freezes}.blade.php`;
  - `resources/css/app.css` (`x-cloak`).
- Translations: `lang/ar.json`, `lang/ar/validation.php`.
- Factories (`hourly()` states) and seeders: two hourly plans and four hourly subscriptions.
- Existing tests extended: plans, status command, payments, freeze, renew, page, dashboard, list, tables, seeders.
- Docs:
  - `docs/FEATURE.md` (C.4, C.9, C.11, C.13, E);
  - `docs/plan/SRS.md` (D-33…D-37, FR-02/03);
  - `docs/GOTCHAS.md` (GOTCHA-006).

## 3. Relevant files

- `app/Services/PaymentService.php`: payments are reused unchanged; full payment calls `markFullyPaid()`.
- `app/Console/Commands/UpdateSubscriptionStatuses.php`: the command the schedule now runs every 5 minutes.

## 4. Calls and call workflow

`POST subscribers/{subscriber}/subscriptions` (`subscribers.subscriptions.store`, `auth`) → `StoreSubscriptionRequest` → `SubscriptionController@store` → `SubscriptionService::create()`. Inside a transaction, with the subscriber row locked:
1. check the subscriber is active and the plan is active;
2. if the plan is hourly, `hourlyStart()` checks the start time, the clock change, that the period isn't already over, the midnight limit and overlaps;
3. D-06 (day-based plans only);
4. D-27 (money owed);
5. `startPeriod()`: snapshots plus `starts_at`/`ends_at`; a free plan goes straight to `markFullyPaid()`.

**Payment:** `PaymentService::record()` → `markFullyPaid()` sets an hourly subscription to scheduled, active or expired.

**Schedule:** `subscriptions:update-statuses` runs every 5 minutes (`withoutOverlapping`):
- day-based rules as before;
- hourly: scheduled → active when `starts_at <= now`; active → expired when `ends_at <= now`.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.9 Plans | Unit choice; hourly plans; unit fixed once used | Medium: covered by the plan tests |
| C.11 Subscriptions | Hourly path, D-06 limited to day plans, status split, 5-minute schedule | Medium: day rules re-tested and unchanged |
| C.12 Payments | `markFullyPaid()` handles hourly | Low: tested |
| Freeze and renewal | D-36 guards; hourly left out of the options | Low: tested |
| C.13 Dashboard | Near expiry is day-based only | Low: tested |

## 6. Implementation guide

- **Dates and times:**
  - An hourly subscription keeps `starts_on = ends_on` = its day, so the date lists, sorting and the D-24 payment-date rule work unchanged.
  - `starts_at`/`ends_at` hold the exact times.
  - The snapshots keep the terms even if the plan changes later.
- **Overlap:** periods are treated as half-open, so 10–12 and 12–14 can follow each other. Pending, active and expired subscriptions block an overlap; cancelled ones don't. The check runs under the subscriber row lock.
- **D-37:** a plan's unit is fixed once it is used. Otherwise a monthly plan switched to hours would leave its subscribers unable to renew, with a misleading message.
- **Clock change:** a start time that doesn't exist on the spring clock-change day is refused. The autumn case is a known limitation (GOTCHA-006).
- **Extending the feature:** room capacity across subscribers is not modelled (out of scope under D-35).

## 7. Debugging guide

- `php artisan schedule:list` shows `*/5 * * * * php artisan subscriptions:update-statuses`.
- To run it once by hand: `php artisan subscriptions:update-statuses`.
- Tests:
  - `vendor/bin/phpunit tests/Feature/Subscription/HourlySubscriptionTest.php`
  - `vendor/bin/phpunit --filter=hourly`

| Symptom | Cause |
|---|---|
| An hourly subscription never becomes active or expired | The scheduler isn't running: production needs cron `* * * * * php artisan schedule:run` |
| "This subscriber already has an hourly subscription at this time." | Overlap, including an expired or pending booking |
| "An hourly subscription must end by midnight…" | Start time plus the plan's hours goes past 24:00 |
| "This plan already has subscriptions…" | D-37: create a new plan instead |
| An hourly plan isn't offered | Inactive plan, or the subscriber owes money (D-27) |

## 8. User guide

The Arabic end-user guide is given in the chat at the end of the task.

## 9. Tasks / tickets

- [x] Plans in hours, hourly subscriptions, status every 5 minutes, D-35 and D-36.
- [x] Code review (separate session): 1 Medium, 3 Low.
  - The unit could change on a plan that was already used → D-37.
  - Clock-change start times → refused, plus GOTCHA-006.
  - A freeze card was shown for hourly subscriptions → removed.
  - A duplicated query on the create page → accepted.
- [x] Security review (separate session): Needs Attention, 3 Low.
  - A non-integer `plan_id` could cause a 500 on PostgreSQL → fixed.
  - Profile photos keep their EXIF data and are served without login → owner decision (below).
  - Row locks are unverified on SQLite → still on the go-live list.
- [x] Tests: 75 new; `vendor/bin/phpunit` 571/571, 3027 assertions; `pint --test` passes; `npm run build` passes.
- [x] Migration `000008` ran on the local PostgreSQL database.
- [x] Browser check (scratch SQLite, Admin, Arabic):
  - switching the unit shows the right fields;
  - an hourly plan is created and labelled "ساعتان";
  - with a current monthly subscription, only hourly plans are offered, with a note;
  - the time field appears for an hourly plan;
  - a booking shows `14:23–16:23` and is active once paid, since its start had passed;
  - overlap, midnight and "already over" are refused with Arabic messages;
  - an hourly subscription shows no freeze card;
  - D-27 blocks the second booking until the first is paid.
- [ ] Owner to confirm D-37 (the unit is fixed once a plan is used).
- [x] Profile photos: metadata stripped on upload (owner approved 2026-12-09; see `docs/foundation/2026-12-09-feature-user-photo.md`). Serving them only to signed-in staff was not requested.
- [ ] On deploy: cron for `schedule:run`; PostgreSQL concurrency check of two simultaneous bookings.
