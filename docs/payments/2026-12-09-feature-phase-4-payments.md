# Phase 4 — Manual payments

## 1. Description

**Requested:** Phase 4 of `docs/plan/ROADMAP.md` (SM-401…SM-405): staff record the payments they receive, and the system shows what has been paid and what remains. A subscription is activated once it's fully paid. Wrong payments are voided by the Admin.

**Delivered:**
- Manual payments (full or partial) on the subscriber page.
- A one-time form token against double submits.
- Activation of a pending subscription when it's fully paid.
- Admin void with a reason.
- Price, paid and remaining per subscription, plus the subscriber's total remaining.
- Payment history.
- A "Has remaining balance" tab in Subscriptions.

**Owner decisions** (SRS §9, approved 2026-12-09):

| Decision | Rule |
|---|---|
| D-02 | Partial payments are allowed. |
| D-17 | Voiding never changes the subscription status. |
| D-21 | Payments are accepted on any subscription that isn't cancelled and still has a balance. |
| D-22 | Payments live on the subscriber page plus a balance tab. There is no separate subscription page. |
| D-23 | A free-plan subscription is treated as paid when it's created. Added after the code review. |
| D-24 | The payment date can't be before the day the subscription was added. |

**How it was built:**
- **Plan and code:** `development-leader`. The first run ended on a network error before writing anything, and the second run completed.
- **Reviews:** code and security reviews ran in separate read-only sessions.
- **Tests:** written by `test-engineer`.

**Status:** Completed with warnings. Not run on PostgreSQL: the row lock and the duplicate-token race are unproven. No load test was run.

## 2. Edited files

**Created**
- `database/migrations/2026_12_09_000004_create_payments_table.php`: the payments table, with a unique `form_token` and an index on `(subscription_id, status)`.
- `app/Enums/PaymentMethod.php` (cash, bank_transfer, card) and `app/Enums/PaymentStatus.php` (confirmed, voided).
- `app/Models/Payment.php`: nothing is mass-assignable. The `money()` normalizer rounds float sums from SQLite to cents.
- `database/factories/PaymentFactory.php`: `confirmed()` and `voided()` states.
- `app/Services/PaymentService.php`: `record()`, `void()`, `history()`, `remainingForSubscriber()`.
- `app/Http/Controllers/PaymentController.php`: `store` and `void`.
- `app/Http/Requests/Payment/{Store,Void}PaymentRequest.php`: each form has its own error bag.
- `resources/views/subscribers/partials/payments.blade.php`: the payments section of the subscriber page.
- Tests:
  - `tests/Feature/Payment/{RecordPayment,VoidPayment,PaymentPages}Test.php`
  - `tests/Unit/Subscription/SubscriptionPaymentBalanceTest.php`
  - `tests/Feature/Database/PaymentsTableTest.php`

**Modified**
- `app/Models/Subscription.php`: `payments()`, `paidAmount()`, `remainingAmount()`, `canReceivePayment()`.
- `app/Services/SubscriptionService.php`: the `view=balance` list. `create()` now activates free-plan subscriptions (D-23).
- `app/Services/SubscriberService.php`: `find()` loads the confirmed paid sum and `created_at`.
- `app/Http/Requests/Subscription/IndexSubscriptionRequest.php`: `view` now accepts `balance`.
- `app/Http/Controllers/SubscriberController.php`: passes the payments and the total remaining to the view.
- `routes/web.php`: the `payment` pattern and two routes.
- `resources/views/subscribers/show.blade.php`: Paid and Remaining columns; the old placeholder replaced by the new section.
- `resources/views/subscriptions/index.blade.php`: the third tab.
- `lang/ar.json`, `lang/ar/validation.php`: Arabic strings and field names. "Void" is now "إلغاء الدفعة".
- Tests: `tests/Feature/NumericRouteIdsTest.php` and `tests/Feature/Subscription/CreateSubscriptionTest.php` (the free-plan case).
- Docs:
  - `docs/plan/SRS.md` (D-02, D-17, D-21…D-24);
  - `docs/plan/TICKETS.md` (SM-401…SM-405 ticked);
  - `docs/FEATURE.md` (C.12, tables, routes, Gates);
  - `docs/GOTCHAS.md` (GOTCHA-005).

## 3. Relevant files

- `app/Providers/AppServiceProvider.php`: the `void-payment` Gate (Admin), defined in Phase 0. `view-payment-totals` stays unused until Phase 6.
- `app/Enums/SubscriptionStatus.php`, `SubscriptionService::markFullyPaid()`: the pending → active or scheduled transition.
- `docs/subscriptions/2026-12-09-feature-hours-bundle.md`: the hours panel on the same page, which still works alongside payments.

## 4. Calls and call workflow

| Method | URI | Name | Middleware |
|---|---|---|---|
| POST | `subscriptions/{subscription}/payments` | `subscriptions.payments.store` | `web`, `auth` |
| PATCH | `payments/{payment}/void` | `payments.void` | `web`, `auth`, `can:void-payment` |
| GET | `subscriptions?view=balance` | `subscriptions.index` | `web`, `auth` |

```mermaid
sequenceDiagram
    participant U as Staff
    participant FR as StorePaymentRequest
    participant S as PaymentService::record
    participant DB as DB
    participant SS as SubscriptionService
    U->>FR: POST amount, paid_on, method, reference, form_token
    FR->>S: validated() (bag payment-{id})
    S->>DB: BEGIN; SELECT subscription FOR UPDATE
    S->>DB: form_token already used? -> return it (AC-7) / refuse if other subscription
    S->>DB: not cancelled; created_at day <= paid_on <= today; 0 < amount <= remaining
    S->>DB: INSERT payment (confirmed, recorded_by)
    alt remaining hits 0 and pending_payment
        S->>SS: markFullyPaid() -> active / scheduled
    end
    S->>DB: COMMIT
    Note over S: UniqueConstraintViolation (simultaneous same token) caught outside the transaction -> existing payment
```

**Void:** `PATCH payments/{id}/void` → `can:void-payment` → `VoidPaymentRequest` → `PaymentService::void()`. That runs one conditional update (`WHERE status = 'confirmed'`); if no row changes, it reports "already voided". It then redirects to the subscriber page.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.12 Payments | New | Covered by the new tests |
| C.11 Subscriptions | Activation through payment; free plans active on create (D-23); balance tab | Medium: `create()` changed. Covered by `CreateSubscriptionTest` |
| C.8 Subscribers | The show page gets new columns and a new section | Low: N+1 test, browser check |
| Hours bundles | Same page | Low: hours tests pass |
| C.10 Interface language | New Arabic strings | Low |

## 6. Implementation guide

- **Money:** amounts are decimal strings handled with bcmath and never floats. SQLite returns sums as floats, so `Payment::money()` rounds them to cents with `number_format` before `bcadd`. PostgreSQL returns exact numeric values.
- **Balance:** only confirmed payments count, and nothing is stored separately. The subscriber page uses one aggregate (a NULL sum means 0, GOTCHA-004). The balance tab compares `round(coalesce(sum(amount), 0), 2)` with the price, so it works on both SQLite and PostgreSQL.
- **Double submit:**
  - Each form render gets a new UUID token, and the column has a unique index.
  - The token is checked under the row lock, before the amount checks.
  - If two identical submits race, the unique-index error is caught outside the failed transaction, which PostgreSQL needs, and the existing payment is returned.
- **Error bags:** the page can hold several forms, so each record or void form has its own bag. If a refusal's form is no longer drawn (for example, someone else paid in full in the meantime), the error shows at the top of the section.
- **Voiding:** the payment is kept and stops counting; the status is unchanged (D-17). An active subscription that gets a balance back appears in the balance tab.
- **Free plans (D-23):** `SubscriptionService::create()` calls `markFullyPaid()` in the same transaction when the price is 0.
- **Blade:** the payments view uses one PHP block because of GOTCHA-005.
- **Deploy:** production PHP needs the bcmath extension. It is declared as `ext-bcmath` in `composer.json`, so `composer install` fails on a server without it.

## 7. Debugging guide

- `php artisan route:list --path=payment` lists the 2 routes.
- Tinker:
  - `App\Models\Subscription::find($id)->remainingAmount()`
  - `App\Models\Payment::where('subscription_id', $id)->get(['amount','status','form_token'])`
- Tests:
  - `vendor/bin/phpunit tests/Feature/Payment`
  - `vendor/bin/phpunit tests/Unit/Subscription/SubscriptionPaymentBalanceTest.php`

**Common errors**

| Message or symptom | Cause |
|---|---|
| "The amount is more than the remaining balance." | Amount over the remaining |
| "This subscription is already fully paid." | Nothing left to pay |
| "Payments can't be recorded on a cancelled subscription." | Subscription is cancelled |
| "The payment date can't be before the subscription was added." | Date earlier than the creation day (D-24) |
| "Payment Already Recorded" | The same form was resubmitted |
| "This form was already used." | Token reused on another subscription |
| 403 on void | The user isn't an Admin |
| "Undefined variable" or ParseError in the payments view | See GOTCHA-005 |

## 8. User guide

The Arabic end-user guide is given in the chat at the end of the phase. In short:
1. Open the subscriber's page and find "Payments".
2. Fill in the amount, date and method, then "Record payment".
3. The subscription becomes active once it's fully paid.
4. The Admin can void a payment with a reason.
5. "Subscriptions → Has remaining balance" lists what is still owed.

## 9. Tasks / tickets

- [x] SM-401: table, model, enums.
- [x] SM-402: balance (no payment, partial, full, voided; float traps).
- [x] SM-403: record a payment and activate on full payment (AC-5, AC-7).
- [x] SM-404: history and balances, no N+1 (AC-6).
- [x] SM-405: Admin void (AC-8).
- [x] Code review (separate session). 1 High, 1 Medium and 2 Low, all fixed:
  - High: free plans stayed pending forever → D-23.
  - Medium: refusals disappeared when their form was no longer drawn → shown at the top.
  - Low: SQLite float sums were truncated → rounded.
  - Low: "Void" read like "Cancel" in Arabic → "إلغاء الدفعة".
- [x] Security review (separate session): Secure, no findings. Its notes were handled:
  - the amount regex now ends with `\z`;
  - the earliest payment date became D-24;
  - `view-payment-totals` is left for Phase 6.
- [x] Tests: full suite `vendor/bin/phpunit` 406/406 passed, 1713 assertions. `vendor/bin/pint --test` and `npm run build` pass. Two Blade compile errors found by the tests were fixed and recorded as GOTCHA-005.
- [x] Browser check (scratch SQLite, Admin, 800px, Arabic):
  - a partial then a full payment turns the subscription active;
  - resubmitting the same form creates no new payment;
  - the reference is escaped;
  - a void keeps the status, gives the balance back and lists the subscription in the balance tab;
  - the Void label reads "إلغاء الدفعة".
- [ ] Run on PostgreSQL: two simultaneous payments, the duplicate-token race, and the `round(coalesce(sum()))` query.
- [x] `ext-bcmath` declared in `composer.json` (owner approved 2026-12-09). `composer update --lock` changed only the lock file's `content-hash` and its platform list; no package versions moved. `composer validate` passes.
- [ ] Employee view not checked in the browser. Tests cover it: no void control and a 403.
- [ ] No 200 RPS load test (needs approval and a staging environment).
