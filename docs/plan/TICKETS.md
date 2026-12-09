# Tickets — initial distribution (simple version)

> Written 2026-12-08 from [`SRS.md`](SRS.md) v1.3. Phases and leader briefs: [`ROADMAP.md`](ROADMAP.md).
>
> **These are candidate tickets.** Each phase runs through `development-leader`, which re-splits it into the final tickets when the phase starts. Tick a ticket here when its final version is delivered.

**Size:** S = under a day, M = 1–2 days. **Blocked by:** SRS §9 decisions that must be approved first (✓ = approved).

## Definition of done (every ticket)

- Validation in a Form Request; Admin-only actions enforced on the server with a Gate or Policy.
- Logic in a Service; the controller stays thin (`docs/ARCHITECTURE.md` §4, §5).
- Writes to more than one row run in a transaction.
- Lists paginated, no N+1 queries.
- PHPUnit tests for the behavior, run with `vendor/bin/phpunit`.
- A task report in `docs/<task-name>/`.

## Index

| ID | Title | Phase | Size | Depends on | Blocked by |
|---|---|---|---|---|---|
| SM-001 ✓ | Install Breeze (Blade), close registration | 0 | M | — | D-14 ✓ |
| SM-002 ✓ | Shared layout and navigation | 0 | S | SM-001 | — |
| SM-003 ✓ | `role` + `is_active` on users, Gates | 0 | M | SM-001 | D-11 ✓ |
| SM-004 ✓ | Admin seeder | 0 | S | SM-003 | — |
| SM-005 ✓ | Staff management (Admin) | 0 | M | SM-002, SM-003 | — |
| SM-101 ✓ | Subscribers table, model, factory | 1 | S | SM-003 | D-13 |
| SM-102 ✓ | Create and edit subscriber | 1 | M | SM-101, SM-002 | D-13 |
| SM-103 ✓ | Subscriber list, search, detail page | 1 | S | SM-101 | — |
| SM-104 ✓ | Activate / deactivate subscriber (Admin) | 1 | S | SM-103 | — |
| SM-201 ✓ | Plans table, model, factory | 2 | S | SM-003 | D-04 |
| SM-202 ✓ | Plan screens (Admin writes, staff view) | 2 | M | SM-201, SM-002 | — |
| SM-301 ✓ | Subscriptions table + status enum + service transitions | 3 | M | SM-101, SM-201 | — |
| SM-302 ✓ | Create subscription | 3 | M | SM-301 | D-06 |
| SM-303 ✓ | Subscriptions on the subscriber page + near-expiry/expired lists | 3 | S | SM-302, SM-103 | D-15 |
| SM-304 ✓ | Daily status command | 3 | S | SM-301 | — |
| SM-305 ✓ | Cancel subscription (Admin) | 3 | S | SM-301 | — |
| SM-306 ✓ | Hours bundle plans (`included_hours`, snapshot) | 3 | S | SM-202, SM-302 | D-20 ✓ |
| SM-307 ✓ | Record and delete hours used | 3 | M | SM-306 | D-20 ✓ |
| SM-401 ✓ | Payments table, model, method enum | 4 | S | SM-301 | D-01 ✓ |
| SM-402 ✓ | Balance calculation (paid / remaining) | 4 | S | SM-401 | D-02 ✓ |
| SM-403 ✓ | Record payment + activate when fully paid | 4 | M | SM-402 | D-02 ✓ |
| SM-404 ✓ | Payment history and balances on pages | 4 | S | SM-402, SM-303 | — |
| SM-405 ✓ | Void payment (Admin) | 4 | S | SM-403 | D-17 ✓ |
| SM-501 ✓ | Freezes table, model | 5 | S | SM-301 | — |
| SM-502 ✓ | Freeze a subscription | 5 | M | SM-501, SM-403 | D-04 ✓ |
| SM-503 ✓ | Unfreeze + end-date extension + daily handling | 5 | M | SM-502, SM-304 | D-03 ✓ |
| SM-504 ✓ | Renew a subscription | 5 | M | SM-402, SM-503 | D-07 ✓ |
| SM-505 ✓ | Freeze and renewal history | 5 | S | SM-502, SM-504 | — |
| SM-601 ✓ | Dashboard counts and payment totals | 6 | S | SM-404, SM-503 | — |
| SM-602 ✓ | Acceptance tests AC-1…AC-15 | 6 | M | all earlier | — |
| SM-603 ✓ | Final security review + docs update | 6 | S | SM-602 | — |

---

## Phase 0 — Foundation ✓ (delivered 2026-12-08, report: `docs/foundation/`)

**SM-001 — Install Breeze (Blade), close registration**
Install `laravel/breeze`, Blade stack, no Vue (**ask the owner first**). Staff login only; remove public registration.
*Done when:* staff log in and out; `/register` isn't reachable; guests are redirected to login.

**SM-002 — Shared layout and navigation**
Breeze's layout as the only layout; a navigation menu (Admin-only links behind `@can`); success flash and validation errors.
*Done when:* every logged-in page uses it.

**SM-003 — `role` + `is_active` on users, Gates**
Migration, `App\Enums\UserRole` (`admin`, `employee`), enum cast. Inactive users can't log in. Gates for the Admin-only rows in SRS §2.4: `manage-staff`, `manage-plans`, `toggle-subscriber`, `cancel-subscription`, `void-payment`, `view-payment-totals`.
*Done when:* each Gate is tested for both roles; the role can't be set from any form except staff management.

**SM-004 — Admin seeder**
Seed one Admin. The password is never committed.
*Done when:* `php artisan db:seed` creates an Admin who can log in.

**SM-005 — Staff management (Admin)**
List, add and deactivate employees.
*Done when:* an Employee gets 403 on every staff-management route; Employees still reach the other logged-in pages.

## Phase 1 — Subscribers ✓ (delivered 2026-12-08, report: `docs/subscribers/`)

**SM-101 — Subscribers table, model, factory**
`full_name`, `phone` (unique), `email` (nullable, unique), `notes`, `is_active`.
*Done when:* the migration runs and the unique constraints exist.

**SM-102 — Create and edit subscriber**
Form Requests with unique rules (ignoring the current record on edit), service, views.
*Done when:* AC-2 (a duplicate phone is refused); both roles can create and edit.

**SM-103 — Subscriber list, search, detail page**
Search by name or phone, filter by active status, pagination; a detail page with empty subscriptions and payments sections for Phases 3 and 4.
*Done when:* search is correct; 404 for an unknown subscriber.

**SM-104 — Activate / deactivate subscriber (Admin)**
Toggle `is_active`, no hard delete.
*Done when:* an Employee gets 403.

## Phase 2 — Plans ✓ (delivered 2026-12-08, report: `docs/plans/`)

**SM-201 — Plans table, model, factory**
`name`, `price` `decimal(10,2)`, `duration_days`, `features` text, `max_freeze_days` (0 = no freezing), `is_active`.
*Done when:* the migration and factory work.

**SM-202 — Plan screens (Admin writes, staff view)**
Admin creates, edits and deactivates (no delete); everyone can view the list and detail.
*Done when:* an Employee gets 403 on writes.

## Phase 3 — Subscriptions

**SM-301 — Subscriptions table + status enum + service transitions**
- Table: subscriber, plan, `previous_subscription_id`, `price_snapshot`, `duration_days_snapshot`, `max_freeze_days_snapshot`, `starts_on`, `ends_on`, `status`, `created_by`.
- `SubscriptionStatus` enum: `pending_payment`, `scheduled`, `active`, `frozen`, `expired`, `cancelled`.
- One service method per allowed transition (SRS FR-03 diagram), including "mark fully paid" for Phase 4; anything else is refused.

*Done when:* a unit test covers each allowed transition and a refused one.

**SM-302 — Create subscription**
Pick an active subscriber, an active plan and a start date. The server computes `ends_on` and copies the plan values, including the price; there is no price field in the form. The status is `pending_payment`. Creating one is refused while the subscriber already has a pending-payment, scheduled, active or frozen subscription (D-06; scheduled added 2026-12-09).
*Done when:* AC-1, AC-3 (changing the plan doesn't change the subscription), AC-4.

**SM-303 — Subscriptions on the subscriber page + near-expiry/expired lists**
Current and past subscriptions on the subscriber page. Paginated lists of subscriptions ending within 7 days, and of expired ones.
*Done when:* the boundary days (0, 7, 8) are tested; no N+1 queries.

**SM-304 — Daily status command**
A scheduled Artisan command: `active` past its end → `expired`; `scheduled` reaching its start → `active`.
*Done when:* AC-9; running it twice changes nothing more.

**SM-305 — Cancel subscription (Admin)**
Cancel from `pending_payment`, `scheduled`, `active` or `frozen`.
*Done when:* an Employee gets 403; cancelled is final.

**SM-306 — Hours bundle plans** (added 2026-12-09, D-20)
Optional `included_hours` on plans (empty = unlimited day plan), copied to the subscription as `included_minutes_snapshot`.
*Done when:* plan validation tested; the snapshot doesn't change when the plan does.

**SM-307 — Record and delete hours used** (added 2026-12-09, D-20)
Staff record date + hours + minutes on an active hours-bundle subscription, within its dates and the remaining balance; when used up it stays active. Admin deletes an entry and the time returns.
*Done when:* refusals tested; Employee 403 on delete; no N+1 on the subscriber page.

## Phase 4 — Payments (manual)

**SM-401 — Payments table, model, method enum**
`subscription_id`, `amount` `decimal(10,2)`, `paid_on`, `method` (`PaymentMethod`: `cash`, `bank_transfer`, `card`), `reference` (nullable), `form_token` (unique), `status` (`confirmed`, `voided`), `recorded_by`, `voided_by`, `voided_at`, `void_reason`. Foreign key without cascade delete.
*Done when:* the migration runs and the unique index exists.

**SM-402 — Balance calculation (paid / remaining)**
One service method each for paid and remaining per subscription, and remaining per subscriber. Only `confirmed` payments count. Nothing stored separately.
*Done when:* unit tests cover no payment, partial, full and voided.

**SM-403 — Record payment + activate when fully paid**
A form on the subscription with a one-time token. Server checks: 0 < amount ≤ remaining. One transaction with `lockForUpdate` on the subscription. When the remaining amount reaches 0, the subscription becomes `active` (start reached) or `scheduled`.
*Done when:* AC-5 (full activates, partial doesn't) and AC-7 (resubmitting the same form creates no second payment); amounts over the remaining are refused.

**SM-404 — Payment history and balances on pages**
Price, paid and remaining on the subscription page; payment history and total remaining on the subscriber page; a "has remaining balance" list.
*Done when:* AC-6; voided payments are shown as voided; no N+1 queries.

**SM-405 — Void payment (Admin)**
Void with a required reason. The payment stays and stops counting. The effect on an already active subscription follows D-17.
*Done when:* AC-8 (an Employee gets 403; the voided payment stays in the history).

## Phase 5 — Freeze & renewal

**SM-501 — Freezes table, model**
`subscription_id`, `starts_on`, `ends_on`, `reason`, `performed_by`, `unfrozen_on`, `unfrozen_by`.

**SM-502 — Freeze a subscription**
Active only; no overlap; total days ≤ `max_freeze_days_snapshot`; it starts today (status `frozen` now) or later (the daily command applies it).
*Done when:* AC-10, with refusal tests for inactive, overlapping and over-limit freezes.

**SM-503 — Unfreeze + end-date extension + daily handling**
Early unfreeze counts the actual days; `ends_on` grows by the frozen days; the daily command starts and ends freezes. Define once whether the end dates are inclusive.
*Done when:* AC-11, with boundary tests.

**SM-504 — Renew a subscription**
- Refused while any earlier subscription of the subscriber has a remaining balance (SM-402); the reason and the amount are shown.
- Allowed for Active within 7 days of its end, or Expired.
- Creates a linked `pending_payment` period at the current plan values, starting the day after the current end, or today.
- One open renewal at most.
- Paid through SM-403.

*Done when:* AC-12 (blocked, then allowed after paying) and AC-13 (the new period follows the old one and the old one is kept); a second open renewal is refused.

**SM-505 — Freeze and renewal history**
Past freezes (with who did them) and the chain of periods on the subscription and subscriber pages.
*Done when:* no N+1 queries.

## Phase 6 — Dashboard & final check

**SM-601 — Dashboard counts and payment totals**
- For everyone: total subscribers; pending-payment, active, frozen, expired and near-expiry subscriptions, with links.
- For Admins only: payments in a chosen date range and the total remaining.

Aggregate queries.
*Done when:* AC-14; Employees don't see the money totals.

**SM-602 — Acceptance tests AC-1…AC-15**
One feature test per acceptance criterion in SRS §7.
*Done when:* all pass, with the command output in the report.

**SM-603 — Final security review + docs update**
`security-reviewer` over every role check and the payment paths (AC-15). Update `docs/FEATURE.md` and `docs/ARCHITECTURE.md` §15.
*Done when:* no open Critical or High findings; the docs match the code.
