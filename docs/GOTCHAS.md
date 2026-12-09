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

- **Date / feature:** 2026-12-09, hours bundles (`Subscription::remainingMinutes()` on the subscriber page).
- **Symptom:** the subscriber page ran an extra `select sum("minutes") …` for each hours-bundle subscription with no usage entries (8 → 18 queries in the N+1 test).
- **Cause:** `withSum('usages', 'minutes')` loads `usages_sum_minutes` as NULL when there are no rows, so a fallback like `$this->usages_sum_minutes ?? $this->usages()->sum('minutes')` runs the query every time.
- **Fix:** check whether the aggregate was loaded with `array_key_exists('usages_sum_minutes', $this->getAttributes())` and cast NULL to 0. Guarded by `SubscriberHoursPageTest` and `SubscriptionRemainingMinutesTest`.

### GOTCHA-005 — Blade: the text `@php` in a comment, or an inline `@php(...)` before a block, breaks the view

- **Date / feature:** 2026-12-09, Phase 4 payments (`resources/views/subscribers/partials/payments.blade.php`).
- **Symptom:** `subscribers.show` returned 500 with `Undefined variable $orphanErrors`, then with `ParseError: syntax error, unexpected identifier …` in the compiled view.
- **Cause:** Blade extracts raw `@php … @endphp` blocks **before** it strips `{{-- --}}` comments. An inline `@php($x = …)` placed before a block, or the literal text `@php` inside a comment, is taken as the start of a block and swallows code up to the next `@endphp`.
- **Fix:** in a view that has a `@php … @endphp` block, don't put an inline `@php(...)` before it (move the line into the block), and never write the text `@php` in a Blade comment. Reproduce with `Blade::compileString()` in tinker.
