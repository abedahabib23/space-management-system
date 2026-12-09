# Phase 5: Freeze and renewal

## 1. Description

**Requested:** Phase 5 of `docs/plan/ROADMAP.md` (SM-501…SM-505, FR-05, FR-06, BR-06, BR-07, AC-10…AC-13):
- staff freeze and unfreeze active subscriptions, and the end date moves by the frozen days;
- staff renew a subscription when nothing is owed;
- the freeze history and the chain of periods are shown on the subscriber page.

**Delivered:**
- The "Freeze and renewal" section on the subscriber page.
- Freeze now or planned for later; early unfreeze; cancelling a planned freeze.
- The daily command starts and ends freezes.
- Renewal into a linked `pending_payment` period, paid through the Phase 4 flow.
- The freeze history and a "Renewal of the period ending …" note on renewal rows.

**Owner decisions** (SRS §9, approved 2026-12-09):

| Decision | Rule |
|---|---|
| D-03 | Freeze days count both ends. An early unfreeze on day X counts start to X-1. A cancelled planned freeze counts 0. |
| D-07 | Renewal is allowed for an Active subscription with 0–7 days left, or an Expired one. It starts the day after the end, or today. |
| D-25 | Renewal is refused when the plan is inactive. |
| D-26 | Freeze and renewal don't mix. |
| D-27 | BR-06 also blocks adding a subscription. Added after the security review. |
| D-28 | No freeze for a deactivated subscriber. |
| D-29 | A renewal fully paid after its planned start starts on the payment day, and its end moves by the same number of days. |

**How it was built:**
- **Plan and code:** `development-leader`, stopping after its self-checks.
- **Reviews:** code and security reviews in separate read-only sessions.
- **Fixes:** made in the main session.
- **Tests:** written by `test-engineer`.

**Status:** Completed with warnings. Row locks are not verified on PostgreSQL, and there is no load test.

## 2. Edited files

**Created**
- `database/migrations/2026_12_09_000005_create_subscription_freezes_table.php`: the `subscription_freezes` table (`starts_on`, `ends_on`, `days`, `status`, `reason`, `performed_by`, `unfrozen_on`, `unfrozen_by`). Foreign keys restrict deletes; 3 indexes.
- `app/Enums/FreezeStatus.php`: planned, running, ended, cancelled; `open()`; `label()`.
- `app/Models/SubscriptionFreeze.php`: nothing mass-assignable; `plannedDays()`.
- `database/factories/SubscriptionFreezeFactory.php`
- `app/Services/FreezeService.php`: `refusal`, `options`, `freeze`, `unfreeze`.
- `app/Services/RenewalService.php`: `refusal`, `options`, `renew`.
- `app/Http/Controllers/SubscriptionFreezeController.php`
- `app/Http/Requests/SubscriptionFreeze/StoreSubscriptionFreezeRequest.php`
- `resources/views/subscribers/partials/freezes.blade.php`
- Tests:
  - `tests/Feature/Subscription/{FreezeSubscription,FreezeDailyCommand,RenewSubscription,FreezeRenewalPage}Test.php`
  - `tests/Unit/Subscription/SubscriptionFreezeDaysTest.php`
- `docs/freeze-renewal/` (this report)

**Modified**
- `app/Services/SubscriptionService.php`:
  - `transition()` can now write extra columns;
  - `startPeriod()` is shared by create and renewal;
  - new `freeze()`, `endFreeze()`, `applyDueFreezes()` and `expire()`;
  - new `createRefusal()`, `owedBy()` and `isolatedAmount()` (D-27);
  - `markFullyPaid()` applies D-29 and expires the renewed period if the nightly run missed it;
  - `cancel()` closes open freezes;
  - `updateStatuses()` runs activate, then freezes, then expire.
- `app/Services/SubscriberService.php`: `find()` loads the freezes, who froze and unfroze them, and the plan's `is_active`.
- `app/Services/SubscriptionUsageService.php`: `currentBundle()` prefers the running bundle over a pending renewal.
- `app/Models/Subscription.php`: `freezes()`, `freezeDaysUsed()`, `freezeDaysLeft()`.
- `app/Http/Controllers/SubscriptionController.php`: `renew()`; `create()` shows the refusal reason; `cancel()` passes the user.
- `app/Http/Controllers/SubscriberController.php`: freeze and renewal options, plus `addRefusal`.
- `app/Console/Commands/UpdateSubscriptionStatuses.php`: a second output line for freezes.
- `routes/web.php`: the `freeze` pattern and 3 routes.
- `resources/views/subscribers/show.blade.php`: the renewal note, the include of the new section, and the reason shown instead of "Add subscription".
- `lang/ar.json` and `lang/ar/validation.php`: the Arabic strings.
- Tests:
  - `tests/Feature/NumericRouteIdsTest.php`;
  - `tests/Feature/Subscription/{CancelSubscription,CreateSubscription}Test.php` (new cases; one existing case now pays the old subscription because of D-27).
- Docs:
  - `docs/plan/SRS.md` (D-03, D-07, D-25…D-29);
  - `docs/plan/TICKETS.md` (SM-501…SM-505 ticked);
  - `docs/FEATURE.md` (C.11, E and F).

## 3. Relevant files

- `app/Services/PaymentService.php`: `remainingForSubscriber()` (BR-06 for renewal) and `record()`, which calls `markFullyPaid()`.
- `app/Enums/SubscriptionStatus.php`: `blocking()` (D-06) and `isCancellable()`.
- `routes/console.php`: `subscriptions:update-statuses` daily at 00:05.
- `docs/payments/2026-12-09-feature-phase-4-payments.md`: the payment flow that renewal reuses.

## 4. Calls and call workflow

| Method | URI | Name | Middleware |
|---|---|---|---|
| POST | `subscriptions/{subscription}/freezes` | `subscriptions.freezes.store` | `web`, `auth` |
| PATCH | `freezes/{freeze}/unfreeze` | `freezes.unfreeze` | `web`, `auth` |
| POST | `subscriptions/{subscription}/renew` | `subscriptions.renew` | `web`, `auth` |

```mermaid
sequenceDiagram
    participant U as Staff
    participant C as Controller
    participant F as FreezeService / RenewalService
    participant S as SubscriptionService
    participant DB as DB
    U->>C: POST freeze (starts_on, ends_on, reason)
    C->>F: freeze() [bag freeze-{id}]
    F->>DB: BEGIN; lock subscription; reload subscriber page data
    F->>F: refusal(): active, subscriber active, max>0, days left, no open renewal
    F->>F: dates (>= today, <= ends_on), no overlap, days <= left
    F->>DB: INSERT freeze (running if today, else planned)
    F->>S: freeze() -> status frozen (if today)
    U->>C: POST renew
    C->>F: renew() [bag renew-{id}]
    F->>DB: BEGIN; lock subscriber, then subscription
    F->>F: refusal(): freeze, status, successors, newest period, 7-day window, other current, subscriber, plan, owed (BR-06)
    F->>S: expire() old period if its end already passed
    F->>S: startPeriod(previous) -> pending_payment (free plan -> markFullyPaid)
```

- **Unfreeze:** `PATCH freezes/{id}/unfreeze` → `FreezeService::unfreeze()`. A planned freeze becomes cancelled. A running one goes through `SubscriptionService::endFreeze()`: the days are counted, `ends_on` moves by them, and the status goes back to active.
- **Daily command:** `subscriptions:update-statuses` → `activateDue()` → `applyDueFreezes()` (each subscription in its own transaction and lock) → `expireEnded()`.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.11 Subscriptions | Freeze, renewal, daily command order; cancelling closes freezes; adding is refused while money is owed (D-27) | Medium: shared service changed. Covered by the new tests and the existing ones |
| C.12 Payments | `markFullyPaid()` shifts a late renewal (D-29) | Low: covered, including the regression for plain subscriptions |
| Hours bundles | `currentBundle()` with a pending renewal; no usage while frozen | Low: tested |
| C.8 Subscribers | New page section and the reason shown in place of "Add subscription" | Low: N+1 test, browser check |
| C.10 Interface language | Around 50 new Arabic strings | Low |

## 6. Implementation guide

- **Counting:** `plannedDays()` = `diffInDays(start, end) + 1`.
  - An early unfreeze on day X counts `min(X − start, planned)`.
  - A freeze ended by the command counts its planned days.
  - Only the days of non-cancelled freezes count toward the plan's freeze limit (D-04).
- **Status changes** always go through `SubscriptionService::transition()`, a conditional update. `ends_on` moves in that same update.
- **Daily order:** activate, then freezes, then expire. Expiry therefore sees the moved end dates. Every write is conditional, so a second run does nothing.
- **Renewal refusal order:**
  1. freeze (D-26);
  2. status (D-07);
  3. open renewal;
  4. already renewed;
  5. an older period while a newer one exists;
  6. 7-day window;
  7. another current subscription (D-06);
  8. inactive subscriber;
  9. inactive plan (D-25);
  10. money owed (BR-06).

  The same `refusal()` feeds the page and the POST, so the page and the server agree.
- **Owed money:**
  - Renewal uses the loaded data (`PaymentService::remainingForSubscriber()`).
  - Adding a subscription uses `SubscriptionService::owedBy()`, a fresh aggregate under the subscriber lock.
  - Amounts are wrapped in Unicode isolation marks so they display correctly in Arabic.
- **Locks:** renewal and create lock the subscriber, then the subscription. Freeze, unfreeze and cancel lock the subscription only. No path locks in reverse order.
- **Views:** a single PHP block at the top of the new partial (GOTCHA-005). Each form has its own error bag (`freeze-`, `unfreeze-`, `renew-`), and errors whose form is no longer drawn show at the top of the section.

## 7. Debugging guide

- `php artisan route:list --path=freez` and `--path=renew`
- `php artisan subscriptions:update-statuses` prints the activated, started, ended and expired counts.
- Tinker:
  - `App\Models\Subscription::find($id)->freezes()->get(['starts_on','ends_on','days','status'])`
  - `app(App\Services\SubscriptionService::class)->owedBy(App\Models\Subscriber::find($id))`
- Tests: `vendor/bin/phpunit tests/Feature/Subscription` and `vendor/bin/phpunit --filter=Renew`

**Common messages**

| Message | Cause |
|---|---|
| "Only :left of :max freeze days are left." | Over the plan's freeze days |
| "This freeze overlaps another freeze of this subscription." | Dates touch another open freeze |
| "This subscription can be renewed from :date." | More than 7 days left |
| "The subscriber still owes :amount. …" | BR-06, for renewal or adding a subscription |
| "Only the latest period can be renewed." | A request for an older period |
| "This freeze has already ended or been cancelled." | Double submit, or the command already ended it |
| "Undefined variable" or ParseError in the freeze view | See GOTCHA-005 |

## 8. User guide

The Arabic end-user guide is given in the chat at the end of the phase. In short:
1. On the subscriber page, open "Freeze and renewal".
2. Fill in the from and to dates, then "Freeze". Use "Unfreeze" to end it early, or "Cancel freeze" before it starts.
3. "Renew" appears in the last 7 days or after expiry, once nothing is owed. Pay the new period from "Payments".

## 9. Tasks / tickets

- [x] SM-501: table, model, enum, factory.
- [x] SM-502: freeze with refusals (AC-10).
- [x] SM-503: unfreeze, end-date extension, daily command (AC-11), with boundary tests.
- [x] SM-504: renewal (AC-12, AC-13); a second open renewal is refused.
- [x] SM-505: freeze history and the chain of periods, no N+1.
- [x] Code review (separate session): 1 Medium, 5 Low; all fixed or accepted.
  - Medium: open freezes left behind by a cancelled subscription → closed in `cancel()`.
  - Low: two periods active at once → the old one is expired on renewal and on payment.
  - Low: duplicated constant and status lists → `NEAR_EXPIRY_DAYS` and `FreezeStatus::open()`.
  - Low: a late command run counts the freeze from its planned start → accepted (the agreed dates).
  - Low: late renewal payment → owner decision D-29.
- [x] Security review (separate session): Needs Attention, 4 Low.
  - The renewal chain could fork through a crafted request → fixed by "Only the latest period".
  - Cancel left freezes open → fixed.
  - BR-06 skipped when adding a subscription → D-27.
  - Freezing a deactivated subscriber → D-28.
- [x] Tests: `vendor/bin/phpunit`, 475/475 passed, 2154 assertions. `vendor/bin/pint --test` and `npm run build` pass.
- [x] Browser check (scratch SQLite, Admin, Arabic). It covered:
  - a 12-day freeze refused at 7 allowed days;
  - a 3-day freeze running at once (status Frozen);
  - unfreezing on its first day (0 days, active again);
  - the reason text escaped;
  - renewal creating a pending period with the note "Renewal of the period ending";
  - D-26 messages on both sides;
  - the renewal window date.
- [ ] Run on PostgreSQL: row locks for freeze/freeze, freeze/renewal and renewal/renewal, and the enum check constraint.
- [ ] The Arabic "0 يوم" for zero days comes from an older shared string. It may need rewording.
- [ ] No 200 RPS load test (needs approval and staging).
