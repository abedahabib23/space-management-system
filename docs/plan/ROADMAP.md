# Roadmap — Membership & Subscriptions (simple version)

> Written 2026-12-08 from [`SRS.md`](SRS.md) v1.3. **Nothing is implemented yet.** Candidate tickets: [`TICKETS.md`](TICKETS.md).
>
> Scope is deliberately small: staff log in, manage subscribers and plans, create subscriptions, **record payments by hand**, freeze and renew subscriptions, and see a simple dashboard. **No payment gateways, no notifications, no subscriber login** (later version).

## How a phase is run

Each phase goes through **`development-leader`**:

1. Approve the decisions the phase lists (SRS §9).
2. Run `claude --agent development-leader` at the project root and paste the phase's **Leader brief**.
3. The leader's `planning-agent` re-splits the phase into the final tickets. The tickets in `TICKETS.md` are a starting point only.
4. Plan → code → code + security review → fixes → tests → light performance check → task report in `docs/<task-name>/`.
5. When the exit criteria hold, tick the tickets and move to the next phase.

No package is installed without the owner's approval (Phase 0 asks for Breeze).

## Phases

```mermaid
flowchart LR
    P0["P0 Foundation"] --> P1["P1 Subscribers"]
    P0 --> P2["P2 Plans"]
    P1 --> P3["P3 Subscriptions"]
    P2 --> P3
    P3 --> P4["P4 Payments"]
    P4 --> P5["P5 Freeze & renewal"]
    P5 --> P6["P6 Dashboard & final check"]
```

| Phase | Name | SRS | Decisions needed | Size |
|---|---|---|---|---|
| 0 | Foundation | §2, §6 security | D-11 ✓, D-14 ✓ | M |
| 1 | Subscribers | FR-01 | D-13 | S |
| 2 | Plans | FR-02 | D-04 | S |
| 3 | Subscriptions | FR-03 | D-06, D-15 | M |
| 4 | Payments (manual) | FR-04, §4.1 | D-01 ✓, D-02, D-17 | M |
| 5 | Freeze & renewal | FR-05, FR-06 | D-03, D-04, D-07 | M |
| 6 | Dashboard & final check | FR-07, §7 | — | S |

Phases 1 and 2 don't depend on each other and can run in either order.

---

## Phase 0 — Foundation

**Goal:** staff log in, every page uses one layout, and the server knows who is Admin and who is Employee.

**Why first:** the app has no login, no layout and no roles yet (`docs/ARCHITECTURE.md` §8, §9). Every later screen needs all three.

**Scope:**
- Laravel Breeze (Blade), for staff only, with public registration closed.
- The shared layout with navigation and flash messages.
- A `role` column (`UserRole` enum: `admin`, `employee`) and `is_active` on `users`.
- Gates for the Admin-only rows of SRS §2.4.
- An Admin seeder.
- Admin screens to add and deactivate employees.

**Exit criteria:**
- Guests are redirected to login.
- Employees get 403 on the Admin-only staff-management screens (SRS §2.4).
- Deactivated users can't log in.

**Leader brief:**
> Phase 0 — Foundation. Read `docs/plan/SRS.md` (§2, §2.4, D-11, D-14) and `docs/plan/TICKETS.md` (SM-001…SM-005), then re-split. Install Laravel Breeze, Blade stack, no Vue (ask the owner before installing), for staff login only, with public registration closed. Add `role` (`UserRole` enum: `admin`, `employee`) and `is_active` to users, Gates for the Admin-only actions in §2.4, an Admin seeder, and Admin screens to add and deactivate employees. Exit: guests redirected, Employees get 403 on the Admin-only staff-management routes, deactivated users can't log in, tests pass.

## Phase 1 — Subscribers

**Goal:** staff add, edit, search and view subscribers; an Admin activates and deactivates them.

**Why here:** it's the first business entity and the simplest, so it sets the module pattern (controller → Form Request → service → model → Blade) that the next phases copy.

**Scope:** FR-01. Unique phone (D-13), search with pagination, a detail page with empty sections for subscriptions and payments (filled in Phases 3 and 4), no hard delete.

**Exit criteria:** AC-2; both roles manage subscribers; only an Admin can deactivate.

**Leader brief:**
> Phase 1 — Subscribers (SRS FR-01, D-13). Read `docs/plan/SRS.md` and `docs/plan/TICKETS.md` (SM-101…SM-104) and re-split. Build the Subscriber module per `docs/ARCHITECTURE.md`: create, edit, show, search with pagination, Admin-only activate/deactivate, no hard delete, unique phone and optional unique email. Exit: AC-2 and the role checks pass.

## Phase 2 — Plans

**Goal:** an Admin manages plans; all staff can view them.

**Why here:** a subscription is created from a plan and copies its price, so plans must exist before Phase 3.

**Scope:** FR-02. Name, price, duration in days, features text, `max_freeze_days`, active flag. Deactivate instead of delete.

**Exit criteria:** an Admin creates, edits and deactivates plans; Employees can view only.

**Leader brief:**
> Phase 2 — Plans (SRS FR-02, D-04). Read `docs/plan/SRS.md` and `docs/plan/TICKETS.md` (SM-201…SM-202) and re-split. Build the Plan module: Admin-only create/edit/deactivate, read-only for Employees. Fields: name, price `decimal(10,2)`, `duration_days`, features text, `max_freeze_days`, `is_active`. Exit: role checks pass, tests pass.

## Phase 3 — Subscriptions

**Goal:** staff create a subscription for a subscriber on a plan; statuses update by themselves every day.

**Why here:** it needs subscribers (P1) and plans (P2). Payments (P4), freeze and renewal (P5) all act on it.

**Scope:**
- FR-03.
- `SubscriptionStatus` enum: `pending_payment`, `scheduled`, `active`, `frozen`, `expired`, `cancelled`.
- Status changes only through service methods. The "fully paid" transition is built here but triggered in Phase 4.
- Price, duration and freeze limit copied from the plan; the price is computed on the server.
- One Active or Frozen subscription per subscriber (D-06).
- Subscriptions shown on the subscriber page.
- Near-expiry (7 days) and expired lists.
- A daily command, added to the scheduler.
- Admin-only cancel.

**Exit criteria:** AC-1, AC-3, AC-4, AC-9.

**Leader brief:**
> Phase 3 — Subscriptions (SRS FR-03, BR-01…BR-03, D-06, D-15). Read `docs/plan/SRS.md` and `docs/plan/TICKETS.md` (SM-301…SM-305) and re-split. Build the Subscription module: status enum (`pending_payment`, `scheduled`, `active`, `frozen`, `expired`, `cancelled`) changed only through service methods; new subscriptions start `pending_payment`; copy price, duration and `max_freeze_days` from the plan on create (price never from input); one Active/Frozen per subscriber; list on the subscriber page; near-expiry (7 days) and expired lists; a daily idempotent command that expires and activates subscriptions; Admin-only cancel. Exit: AC-1, AC-3, AC-4, AC-9.

## Phase 4 — Payments (manual)

**Goal:** staff record the payments they receive; the system shows paid and remaining amounts and activates a subscription once it is fully paid.

**Why here:** it needs subscriptions (P3), and renewal (P5) depends on knowing what is still unpaid.

**Scope:**
- FR-04, §4.1.
- A `payments` table linked to one subscription.
- Method enum: cash, bank transfer, card.
- Partial payments allowed (D-02).
- Server checks: 0 < amount ≤ remaining.
- Duplicate-submit protection: a one-time token on the form, stored with a unique index.
- Recording runs in one transaction with a row lock on the subscription. When the balance reaches zero, the subscription becomes `active` or `scheduled`.
- Balances shown on the subscription and subscriber pages, plus payment history.
- Admin-only void with a reason (D-17).

**Out of scope:** payment gateways, invoices, refunds.

**Exit criteria:** AC-5, AC-6, AC-7, AC-8.

**Risk:** two staff members paying the same subscription at the same moment. The row lock covers it; SQLite can't prove it, so at least one manual or Postgres check is advisable.

**Leader brief:**
> Phase 4 — Manual payments (SRS FR-04, §4.1, BR-04, BR-05, BR-09; D-01, D-02, D-17). Read `docs/plan/SRS.md` and `docs/plan/TICKETS.md` (SM-401…SM-405) and re-split. Build payment recording against one subscription: amount, date, method enum (`cash`, `bank_transfer`, `card`), optional reference, recorded_by; partial payments allowed; server checks 0 < amount ≤ remaining; a one-time form token with a unique index against double submit; one transaction with `lockForUpdate` on the subscription; when the balance hits zero move it to `active` or `scheduled`; show price, paid and remaining; payment history; Admin-only void with reason (payment stays, stops counting). No payment gateway. Exit: AC-5…AC-8.

## Phase 5 — Freeze & renewal

**Goal:** staff freeze and unfreeze active subscriptions, and renew subscriptions when nothing is left unpaid.

**Why here:** freezing changes end dates and renewal depends on them. Renewal also needs the balances from Phase 4.

**Scope:**
- **Freeze:** FR-05. A `freezes` table; Active only; no overlap; capped by `max_freeze_days`; early unfreeze; end date extended by the actual frozen days; the daily command starts and ends freezes; the staff member who did it is recorded.
- **Renewal:** FR-06.
  - Blocked while any earlier subscription has a remaining balance; the reason and the amount are shown.
  - Allowed for Active within 7 days of its end, or Expired.
  - The new period starts as `pending_payment`, linked to the previous one, and starts the day after the current end or today.
  - At most one open renewal.
  - Paying it in full uses the Phase 4 flow, which moves it to `scheduled` or `active`.

**Exit criteria:** AC-10, AC-11, AC-12, AC-13.

**Leader brief:**
> Phase 5 — Freeze & renewal (SRS FR-05, FR-06, BR-06, BR-07, D-03, D-04, D-07). Read `docs/plan/SRS.md` and `docs/plan/TICKETS.md` (SM-501…SM-505) and re-split. Freeze: Active only, no overlap, total days ≤ the copied `max_freeze_days`, early unfreeze, end date extended by the actual frozen days, the daily command handles start and end, history with who did it. Renewal: blocked while any earlier subscription has a remaining balance (show the reason and amount); allowed for Active within 7 days of end or Expired; creates a linked `pending_payment` period starting the day after the current end or today; one open renewal at most; payment reuses the Phase 4 flow (don't duplicate the balance logic). Define inclusive/exclusive date rules once and test the boundaries. Exit: AC-10…AC-13.

## Phase 6 — Dashboard & final check

**Goal:** a simple dashboard, then one final pass to confirm the whole app meets the SRS.

**Scope:**
- The FR-07 counts.
- Payments in a date range and total remaining, for Admins only.
- One feature test per acceptance criterion (AC-1…AC-15).
- A final security review of the role and money paths.
- `docs/FEATURE.md` and `docs/ARCHITECTURE.md` §15 updated.

**Exit criteria:** all ACs pass; no open Critical or High findings; the docs match the code.

**Leader brief:**
> Phase 6 — Dashboard & final check (SRS FR-07, §7). Read `docs/plan/SRS.md` and `docs/plan/TICKETS.md` (SM-601…SM-603) and re-split. Build the dashboard counts (subscribers; pending-payment, active, frozen, expired and near-expiry subscriptions) and, for Admins only, payments in a chosen date range and total remaining, with aggregate queries. Then add one feature test per AC-1…AC-15, run a security review of role checks and payment paths, and update `docs/FEATURE.md` and `docs/ARCHITECTURE.md` §15. Exit: all ACs pass with evidence.
