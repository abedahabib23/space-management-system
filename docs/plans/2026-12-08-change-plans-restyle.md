# Plans pages restyle

## 1. Description

The owner asked for the Phase 2 Plans pages to be restyled to match the rest of the app (`/quick-development restyle the pages in this phase`, using the frontend-design approach). The pages keep the existing pine/tape `ui-*` system. Nothing new was added to `app.css`.

- **List (`/plans`):** a "rate board", like the price list at a front desk. Each plan is a row showing:
  - the name and an Active/Inactive marker;
  - the duration;
  - a thin bar with the share of the plan that can be frozen, in floor-tape yellow;
  - a preview of the first three features;
  - the price, large on the right, with `ILS` next to it.

  Inactive plans are muted. The table is gone, so there is no horizontal scrolling on mobile.
- **Plan page (`/plans/{plan}`):** a terms panel. The price is the large element ("45.00 ILS for 30 days"), next to a duration bar with the freeze allowance marked in tape. Features are listed one per line, in two columns on wide screens, with "No features listed." when there are none.
- **Add and edit forms:** Price (ILS), Duration and Max freeze days sit side by side in one row on wide screens. The hints are clearer, and they are linked to their fields with `aria-describedby`.

Status: **Completed**. One small backend change was needed; see §6.

## 2. Edited files

- `resources/views/plans/index.blade.php`: the table is replaced by a rate-board `<ul>` list with a feature preview. The filter, `@can` controls, empty states and pagination are unchanged.
- `resources/views/plans/show.blade.php`: a terms panel (price and the duration/freeze bar) and a features list. The Edit/Deactivate/Activate controls are unchanged.
- `resources/views/plans/partials/fields.blade.php`: a 3-column row for the terms, the hints linked with `aria-describedby`, and the features field marked optional.
- `resources/views/plans/partials/freeze-bar.blade.php` (**new**): a decorative bar (`aria-hidden`). Its width is `max_freeze_days / duration_days`, with at least 3% so a small allowance still shows. The size comes from `$class`.
- `app/Services/PlanService.php`: `paginate()` now selects `features` as well, for the list preview.
- `tests/Feature/Plan/PlanManagementTest.php`:
  - `test_features_are_escaped_and_keep_line_breaks` is renamed to `test_features_are_escaped_and_listed_one_per_line`. It now checks escaped list items in order, with blank lines and spaces trimmed.
  - The two `45.00 ILS` checks now use `assertSeeText`, because the price and currency are separate spans on one line.
  - New: `test_index_previews_the_first_three_features_escaped`.
- `docs/FEATURE.md`: the Plans entry is updated for the selected columns, the features display and the new partial.

## 3. Relevant files

- `resources/css/app.css`: the `ui-*` classes and theme colors that were reused.
- `resources/views/plans/create.blade.php`, `edit.blade.php`: they include the fields partial, and are unchanged.
- `docs/GOTCHAS.md` GOTCHA-001: the `relative overflow-x-auto` table rule. It no longer applies here, since the list has no table.

## 4. Calls and call workflow

Unchanged:

- `GET /plans` (`plans.index`) → `IndexPlanRequest` → `PlanController@index` → `PlanService::paginate()` → `plans.index`
- `GET /plans/{plan}` (`plans.show`) → `PlanController@show` → `plans.show`
- `GET /plans/create` and `/plans/{plan}/edit` (`can:manage-plans`) → form views → the fields partial

The only query change is the extra `features` column in the list `SELECT`.

## 5. Affected features

- **Plans (C.9):** visual change only. Routes, validation and authorization are unchanged.
  - Risk is low: the full suite passes.
  - Per page, the list query now reads up to 30 × 2000 characters of `features`. That's negligible at this size.

## 6. Implementation guide

- **Why the service changed:** the list query selected only some columns, so the feature preview was always empty in the browser. The tests didn't catch it, because they build models that aren't loaded through that select. Adding `features` to the select is the smallest fix. The new list test covers it.
- **Feature lines:** both pages split `features` the same way: `preg_split('/\R/')`, then `trim`, dropping empty lines. Output always goes through `{{ }}`, so it stays escaped.
- **Price and currency:** they're kept on one line in two spans, so the visible text reads `45.00 ILS` (the owner's ILS-next-to-every-amount rule).
- **Freeze bar:** it is decorative only. The same fact is always written next to it ("Freeze up to 7 days" or "No freezing").

## 7. Debugging guide

- Feature preview empty on the list: check that `PlanService::paginate()` still selects `features`.
- Tests: `vendor/bin/phpunit tests/Feature/Plan`, or one test with `--filter=test_index_previews_the_first_three_features_escaped`.
- Compiled views are in `storage/framework/views`. Run `php artisan view:clear` if a change doesn't show.

## 8. User guide

- **All staff:** go to **Plans** in the top bar.
  - Each plan shows its price, length, how many days can be frozen, and its first features.
  - Use the Status filter for Active or Inactive.
  - Click a plan's name for the full terms and features list.
- **Admin only:** **Add plan**, **Edit**, and **Deactivate**/**Activate** on the plan page.
  - Errors show under each field, and the values you typed are kept.

## 9. Tasks / tickets

- [x] Restyled the list, the plan page and the add/edit forms.
- [x] Fixed the empty feature preview: the list query now selects `features`.
- [x] Updated the two affected tests and added a list preview test.
- [x] `npm run build` succeeds.
- [x] `vendor/bin/phpunit tests/Feature/Plan`: 70/70 pass.
- [x] Full `vendor/bin/phpunit`: 221/221 pass (860 assertions).
- [x] `vendor/bin/pint` passes on the changed PHP files.
- [x] Browser check on a local scratch SQLite DB:
  - as an Employee (list and plan pages) and as an Admin (plan page controls, edit form, add form with validation errors);
  - at 1024×768 and 375px mobile;
  - no horizontal overflow on the list, plan page or add form.
- [ ] Not checked on PostgreSQL.
