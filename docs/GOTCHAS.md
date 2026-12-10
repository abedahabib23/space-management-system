# GOTCHAS — non-obvious problems and their fixes

This file records errors whose cause was **not obvious**: a cause far from where the error appeared, an unexpected interaction between features, or easy-to-forget Laravel, PHP, PostgreSQL/SQLite or JavaScript behavior. It isn't a log of every error.

- Entries are added or updated after a **verified** fix, following the `error-resolution` skill (`.claude/skills/error-resolution/SKILL.md`, §5).
- Search here first when an error looks familiar (by exception type, message, feature or file). A match is a starting hypothesis; confirm that the context matches before reusing the fix.
- Update a matching entry instead of adding a duplicate. Number new entries in sequence (`GOTCHA-001`, `GOTCHA-002`, ...).
- Only verified facts. Never record secrets, credentials, `.env` values or user data.

## Entries

### GOTCHA-001 — Page scrolls sideways on mobile although the table is in `overflow-x-auto`

- **Date / feature:** 2026-12-08, Subscribers list (`resources/views/subscribers/index.blade.php`).
- **Symptom:** on a 375 px screen the whole page could be panned sideways; `document.documentElement.scrollWidth` was 828 while `document.body.scrollWidth` was 375.
- **Cause:** the Edit link in each row contains a `<span class="sr-only">`, and Tailwind's `sr-only` is `position: absolute`. With no positioned ancestor, its containing block is the page, not the scroll wrapper, so `overflow-x-auto` doesn't clip it and it widens the document.
- **Fix:** add `relative` to the scroll wrapper (`<div class="relative overflow-x-auto">`). Verified in the browser: `scrollWidth` went from 828 to 375.
- **Also fixed:** `resources/views/staff/index.blade.php` had the same pattern. Its `scrollWidth` went from 608 to 375 with the same change, also verified in the browser.

### GOTCHA-002 — In Arabic (RTL) the select arrow covers the selected text

- **Date / feature:** 2026-12-08, Arabic/English interface (`resources/css/app.css`, `.ui-select`).
- **Symptom:** with `<html dir="rtl">`, the status filter showed "الكل" with the dropdown arrow drawn on top of it, on the right.
- **Cause:** `@tailwindcss/forms` always places the arrow with `background-position: right …`, whatever the direction. `.ui-select` already used logical padding (`pe-10` = left in RTL), so the text sat on the right, right under the arrow.
- **Fix:** `[dir='rtl'] .ui-select { background-position: left 0.5rem center; }` in the components layer. Verified in the browser: the arrow moved to the left and the text no longer overlaps.

### GOTCHA-003 — `dir="ltr"` on a table cell or block left-aligns it on Arabic pages

- **Date / feature:** 2026-12-08, Arabic/English interface (phone column in `subscribers/index`, phone in `subscribers/show`, price in `plans/show`).
- **Symptom:** on Arabic pages the phone number or price sat on the left while its heading was on the right.
- **Cause:** `dir` changes the element's own `text-align: start`, so a `<td dir="ltr">` or `<p dir="ltr">` aligns left in an RTL page. The values need `dir="ltr"` only so the digits and the "ILS" code keep their order.
- **Fix:** put `dir="ltr"` on an inner `<span>` around the value (it isolates the text without changing the block's alignment). Verified in the browser.

### GOTCHA-004 — `withSum()` gives NULL, not 0, when there are no related rows

- **Date / feature:** 2026-12-09, first hit in the hours bundles (since removed); the same pattern is used for payments (`Subscription::paidAmount()` with the `paid_sum` aggregate).
- **Symptom:** the subscriber page ran an extra `select sum(…)` for each subscription with no related rows (8 → 18 queries in the N+1 test).
- **Cause:** `withSum('payments as paid_sum', 'amount')` loads `paid_sum` as NULL when there are no rows, so a fallback like `$this->paid_sum ?? $this->payments()->sum('amount')` runs the query every time.
- **Fix:** check whether the aggregate was loaded with `array_key_exists('paid_sum', $this->getAttributes())` and treat NULL as 0. Guarded by `tests/Unit/Subscription/SubscriptionPaymentBalanceTest.php` and the N+1 test in `tests/Feature/Payment/PaymentPagesTest.php`.

### GOTCHA-005 — Blade: the text `@php` in a comment, or an inline `@php(...)` before a block, breaks the view

- **Date / feature:** 2026-12-09, Phase 4 payments (`resources/views/subscribers/partials/payments.blade.php`).
- **Symptom:** `subscribers.show` returned 500 with `Undefined variable $orphanErrors`, then with `ParseError: syntax error, unexpected identifier …` in the compiled view.
- **Cause:** Blade extracts raw `@php … @endphp` blocks **before** it strips `{{-- --}}` comments. An inline `@php($x = …)` placed before a block, or the literal text `@php` inside a comment, is taken as the start of a block and swallows code up to the next `@endphp`.
- **Fix:** in a view that has a `@php … @endphp` block, don't put an inline `@php(...)` before it (move the line into the block), and never write the text `@php` in a Blade comment. Reproduce with `Blade::compileString()` in tinker.

### GOTCHA-006 — Clock changes (Asia/Jerusalem) and hourly subscriptions

- **Date / feature:** 2026-12-09, hourly plans (`SubscriptionService::hourlyStart()`).
- **Symptom:** a start of 02:30 on the spring clock-change day was saved as 03:30 without warning; on the autumn day a period from 00:30 for 2 hours ends at an ambiguous 01:30, which the status command can treat as an hour early.
- **Cause:** `Carbon::createFromFormat()` moves a wall-clock time that doesn't exist an hour on, and `addHours()` adds elapsed time; `starts_at`/`ends_at` are stored as plain local timestamps.
- **Fix:** a start time that doesn't round-trip (`$startsAt->format('H:i') !== $startTime`) is refused with a message. The autumn case (starts between 00:00 and 02:59 on one night a year) is accepted as a known limitation.

### GOTCHA-007 — SQLite: `foreignId()->constrained()` on an existing table drops enum CHECKs and fails on expression indexes

- **Category:** Database
- **Severity:** Medium
- **Flag:** `NON_OBVIOUS_ROOT_CAUSE`
- **Date / feature:** 2026-12-09, delete and restore (`database/migrations/2026_12_09_000009_add_soft_deletes_to_core_tables.php`), Plans / User accounts / Subscribers.
- **Symptom:** with `Schema::table('plans', fn ($t) => $t->foreignId('deleted_by')->nullable()->constrained('users'))`, every test failed with `near ")": syntax error … create unique index "plans_name_lower_unique" on "plans" ()`. After dropping and re-creating that index around the change, `PlansTableTest::test_unknown_duration_unit_is_rejected_by_the_database` failed: an unknown `duration_unit` was accepted.
- **Root Cause:** SQLite can't add a foreign key with `ALTER TABLE`, so Laravel rebuilds the table (new table, copy, rename) from the column list it reads back. The rebuild re-creates indexes by column name, so an expression index (`lower(name)`) comes back with no columns, and it writes plain `varchar` columns, so the `check (… in (…))` constraints of enum columns (`plans.duration_unit`, `users.role`) are silently lost. PostgreSQL is not affected (it adds the constraint in place).
- **Solution:** add the column with plain SQL, which SQLite accepts without a rebuild for a nullable column, and which gives PostgreSQL the same type and constraint name as `foreignId()`: `ALTER TABLE {table} ADD COLUMN deleted_by bigint CONSTRAINT {table}_deleted_by_foreign REFERENCES users (id) ON DELETE RESTRICT`. `down()` still uses `dropConstrainedForeignId()` (a rebuild on SQLite), with the expression index dropped first and re-created after; on SQLite a rollback therefore loses the enum CHECKs of those tables (tests never roll back; PostgreSQL keeps them).
- **Prevention:** on a table with enum columns or an expression index, don't add a foreign key with the schema builder on SQLite; check `select sql from sqlite_master where name = '<table>'` after migrating (an in-memory run in tinker with `--database=sqlite`). The DB tests that insert an invalid enum value catch the lost CHECK.
- **Related Files:** `database/migrations/2026_12_09_000009_add_soft_deletes_to_core_tables.php`, `database/migrations/2026_12_08_000003_add_case_insensitive_unique_name_to_plans_table.php`, `tests/Feature/Database/PlansTableTest.php`.

### GOTCHA-008 — A resource's DELETE URL is the same as its show URL

- **Date / feature:** 2026-12-10, soft delete tests (subscribers, plans, staff).
- **Symptom:** `assertDontSee(route('subscribers.destroy', $subscriber))` failed although the page had no Delete button.
- **Cause:** `subscribers.destroy` and `subscribers.show` are both `/subscribers/{id}`; the page links to itself (breadcrumbs, forms), so the URL is always in the HTML.
- **Fix:** assert on the form instead, e.g. `action="…/subscribers/1"` together with `name="_method" value="DELETE"`, or on the button text.
