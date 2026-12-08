# Plans: owner decisions applied (currency, case-insensitive names, numeric route ids)

## 1. Description

After Phase 2 the owner settled three open points (2026-12-08):
1. **Currency label:** prices show **ILS**.
2. **Plan names** are unique **regardless of case**: "Gold" and "gold" count as the same name. The other Phase 2 defaults stay as they were.
3. **Non-numeric ids** in URLs, such as `/plans/abc`, must return **404**. On PostgreSQL they returned 500, because the text reached the integer query.

All three are delivered. **Status:** Completed.

## 2. Edited files

- `config/app.php`: new `currency` key, value `'ILS'`. It's the app's single currency (SRS §4.1).
- `resources/views/plans/index.blade.php`, `show.blade.php`: price followed by `config('app.currency')`.
- `resources/views/plans/partials/fields.blade.php`: the Price label shows "(ILS)".
- `app/Models/Plan.php`: new `Plan::nameTaken(string $name, ?int $ignoreId)`. It compares `lower(name)`.
- `app/Http/Requests/Plan/StorePlanRequest.php`, `UpdatePlanRequest.php`: the `name` rule now uses a closure calling `Plan::nameTaken()` instead of `Rule::unique`. Update ignores the plan being edited.
- `database/migrations/2026_12_08_000003_add_case_insensitive_unique_name_to_plans_table.php` (**new**): the unique expression index `plans_name_lower_unique` on `lower(name)`. The earlier plans migration wasn't edited.
- `routes/web.php`: `Route::pattern()` restricts `plan`, `subscriber` and `user` to `[0-9]+`.
- Tests:
  - `tests/Feature/Plan/PlanManagementTest.php`: case-insensitive duplicate refused; own name in another case accepted on update; currency shown on the list and detail pages; 3 non-numeric plan routes return 404.
  - `tests/Feature/Database/PlansTableTest.php`: the database refuses "gold" after "Gold".
  - `tests/Feature/NumericRouteIdsTest.php` (**new**): non-numeric subscriber and staff ids return 404.
- `docs/FEATURE.md` (C.9), `docs/ARCHITECTURE.md` (§10 migrations table), `docs/plans/2026-12-08-feature-phase-2-plans.md` (open items ticked).

## 3. Relevant files

- `app/Http/Controllers/PlanController.php`, `SubscriberController.php`, `StaffController.php`: use route model binding on the restricted parameters. Not changed.
- `routes/auth.php`: uses `{id}` and `{token}`, so the patterns don't affect it.

## 4. Calls and call workflow

- **Create or edit a plan:** `POST /plans` or `PUT /plans/{plan}` → `auth` → `can:manage-plans` → `StorePlanRequest` or `UpdatePlanRequest` → the name closure runs `Plan::nameTaken()`, one `select exists … where lower(name) = ?` query → controller → `PlanService`.
- **Non-numeric id:** `GET /plans/abc` matches no route → 404. No query runs.

## 5. Affected features

- **C.9 Plans:**
  - name uniqueness now ignores case;
  - prices show ILS.

  Risk: low, covered by tests.
- **C.8 Subscribers, C.7 Staff Management:** only the route parameter pattern changed. Numeric ids work as before. Risk: very low.

## 6. Implementation guide

- **Why a closure rule plus a DB index:**
  - `Rule::unique` compares the exact value, so it can't ignore case.
  - The closure gives the user a validation message.
  - The `lower(name)` index makes the database refuse a case-only duplicate even under a race.
- **Why `Route::pattern` instead of `whereNumber` on each route:** one line per parameter covers every route that uses it, including resource routes.
- **Currency:** later amounts (subscriptions, payments) should also print `config('app.currency')`.

## 7. Debugging guide

- **"The name has already been taken." for a different-looking name:** another plan has the same name in another case. Check in tinker with `Plan::nameTaken('gold')`.
- **A 404 on a URL with a text id** is intended.
- **Tests:**
  - `vendor/bin/phpunit tests/Feature/Plan tests/Feature/Database/PlansTableTest.php tests/Feature/NumericRouteIdsTest.php`
  - `php artisan route:list --path=plans` checks the routes.

## 8. User guide

- **Plans:** every price shows "ILS". An Admin can't add a plan named "gold" if "Gold" exists; the form shows "The name has already been taken."
- **A mistyped address** such as `/plans/abc` shows "Not Found" instead of an error page.

## 9. Tasks / tickets

- [x] Currency label ILS on the plan pages.
- [x] Case-insensitive unique plan names: validation and DB index.
- [x] Numeric-only `plan`, `subscriber` and `user` route parameters.
- [x] `vendor/bin/phpunit`: 220 tests passing, 857 assertions.
- [x] `npm run build` succeeded.
- [x] The new migration ran, rolled back and ran again on a scratch SQLite database.
- [ ] Not verified on PostgreSQL. The `lower(name)` index and the 404 behaviour should be checked once the local PostgreSQL database is set up.
- [ ] SQLite's `lower()` folds only ASCII letters; PostgreSQL folds all. Accented or other non-ASCII names may compare differently in tests than in production.
