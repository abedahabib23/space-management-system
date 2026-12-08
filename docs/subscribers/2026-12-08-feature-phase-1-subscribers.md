# Phase 1 Subscribers: list, search, add, view, edit, activate / deactivate

- **Date:** 2026-12-08
- **Type:** feature
- **Performance report:** [`2026-12-08-performance-phase-1-subscribers.md`](2026-12-08-performance-phase-1-subscribers.md) (not duplicated here)

## 1. Description

**Requested:** Phase 1 of the membership roadmap: the Subscribers module (SRS FR-01, decision D-13 approved 2026-12-08, acceptance criterion AC-2; tickets SM-101 to SM-104).

**Delivered:**
- A `subscribers` table, model, factory and service.
- Any signed-in staff member (Admin or Employee) can list subscribers (30 per page, newest first), search by name (case-insensitive) or phone, filter by Active / Inactive, add, view and edit subscribers.
- Phones are normalized (spaces, `-`, `.`, `(`, `)` removed; a leading `+` kept) before validation, and must be unique. Email is optional and unique, and is lowercased before validation.
- New subscribers are always active; `is_active` never comes from input.
- Only the Admin can activate or deactivate a subscriber (`toggle-subscriber` Gate).
- No delete route. The detail page shows empty "Subscriptions" and "Payments" sections for later phases.
- A "Subscribers" menu link for all staff (desktop and responsive menus).

**Status:** Completed with warnings. The warnings are the Low review and performance findings (§9), and that nothing was measured on PostgreSQL and no 200 RPS load test was run.

## 2. Edited files

**New:**
- `database/migrations/2026_12_08_000001_create_subscribers_table.php`: `full_name`, `phone` string(16) unique, `email` nullable unique, `notes` text nullable, `is_active` default `true` + index (`database/migrations/2026_12_08_000001_create_subscribers_table.php:11-19`).
- `app/Models/Subscriber.php`: `$fillable` without `is_active` (`:14-19`), boolean cast (`:21-26`), static `normalizePhone()` (`:28-31`).
- `database/factories/SubscriberFactory.php`: default state and `inactive()` state (`:32-37`).
- `app/Services/SubscriberService.php`: `PER_PAGE = 30`; `paginate()` with escaped name search, phone search and status filter (`:16-42`); `create()` (`:47-54`), `update()` (`:59-64`), `activate()` / `deactivate()` (`:66-76`), `escapeLike()` (`:78-81`).
- `app/Http/Requests/Subscriber/IndexSubscriberRequest.php`: `search` max 100, `status` in `active`/`inactive`, `$redirectRoute = 'subscribers.index'`.
- `app/Http/Requests/Subscriber/StoreSubscriberRequest.php`: phone normalization in `prepareForValidation()` (`:16-21`) and rules (`:23-31`).
- `app/Http/Requests/Subscriber/UpdateSubscriberRequest.php`: same as Store, with `sometimes` and `unique()->ignore()` on the current subscriber (`:23-31`).
- `app/Http/Requests/Subscriber/ToggleSubscriberRequest.php`: `authorize()` re-checks `toggle-subscriber` (`:9-12`).
- `app/Http/Controllers/SubscriberController.php`: thin controller (`index`, `create`, `store`, `show`, `edit`, `update`, `activate`, `deactivate`).
- `resources/views/subscribers/{index,create,edit,show}.blade.php`.
- Tests: `tests/Feature/Subscriber/SubscriberManagementTest.php`, `tests/Feature/Subscriber/SubscriberSearchTest.php`, `tests/Feature/Database/SubscribersTableTest.php`, `tests/Unit/Subscriber/SubscriberPhoneNormalizationTest.php`.

**Modified:**
- `routes/web.php`: `Route::resource('subscribers', …)->except(['destroy'])` under `auth` (`routes/web.php:26-28`); `subscribers.activate` / `subscribers.deactivate` under `['auth', 'can:toggle-subscriber']` (`routes/web.php:30-33`).
- `resources/views/layouts/navigation.blade.php`: "Subscribers" link for all staff, desktop (`:18-20`) and responsive (`:81-83`).
- `docs/FEATURE.md`: new C.8 Subscribers section, rows in B, D, E and F, the C.4 Gate list (`toggle-subscriber` is now in use), and the C.8 test file list.
- `docs/ARCHITECTURE.md`: §2 directory tree, §5, §6, §7, §9, §10 and §15 updated with the Subscriber module.

## 3. Relevant files

- `app/Providers/AppServiceProvider.php:26`: the `toggle-subscriber` Gate (Admin only), defined in Phase 0 and first used here.
- `bootstrap/app.php:16`: `EnsureUserIsActive` in the `web` group, so inactive staff are logged out before reaching any subscriber route.
- `resources/views/layouts/app.blade.php`: the app layout that shows the `success` flash.
- `app/Http/Controllers/StaffController.php`, `app/Services/StaffService.php`, `app/Http/Requests/Staff/*`: the Phase 0 module this one follows.
- `.claude/agents/coding-agent.md`: the coding templates (controller, service, Form Requests, migration, routes).
- `docs/plan/SRS.md`, `docs/plan/ROADMAP.md`, `docs/plan/TICKETS.md`: FR-01, D-13, AC-2, SM-101 to SM-104 (not edited by this task).

## 4. Calls and call workflow

All routes are in the `web` group (with `EnsureUserIsActive`) and need `auth`. `php artisan route:list --except-vendor --path=subscribers` lists 8 routes:

| Method | URI | Name | Extra middleware |
|---|---|---|---|
| GET | `subscribers` | `subscribers.index` | — |
| GET | `subscribers/create` | `subscribers.create` | — |
| POST | `subscribers` | `subscribers.store` | — |
| GET | `subscribers/{subscriber}` | `subscribers.show` | — |
| GET | `subscribers/{subscriber}/edit` | `subscribers.edit` | — |
| PUT, PATCH | `subscribers/{subscriber}` | `subscribers.update` | — |
| PATCH | `subscribers/{subscriber}/activate` | `subscribers.activate` | `can:toggle-subscriber` |
| PATCH | `subscribers/{subscriber}/deactivate` | `subscribers.deactivate` | `can:toggle-subscriber` |

No `destroy` route.

**Paths:**
- **List:** `GET /subscribers` → `IndexSubscriberRequest` (invalid filters redirect to `subscribers.index`) → `SubscriberController@index` (`app/Http/Controllers/SubscriberController.php:18-24`) → `SubscriberService::paginate()` → one `count` and one `select` query → `subscribers.index` view.
- **Create:** `POST /subscribers` → `StoreSubscriberRequest` (normalize phone, validate) → `SubscriberController@store` (`:31-38`) → `SubscriberService::create()` → redirect to `subscribers.index` with "Subscriber Created Successfully".
- **Update:** `PUT /subscribers/{subscriber}` → `UpdateSubscriberRequest` → `SubscriberController@update` (`:50-57`) → `SubscriberService::update()` → redirect to `subscribers.index` with "Subscriber Updated Successfully".
- **Activate / deactivate:** `PATCH /subscribers/{subscriber}/activate|deactivate` → `can:toggle-subscriber` → `ToggleSubscriberRequest` → `SubscriberController@activate|deactivate` (`:59-75`) → `SubscriberService::activate()|deactivate()` → redirect to `subscribers.show` with "Subscriber Activated Successfully" / "Subscriber Deactivated Successfully".
- **Show / edit:** route-model binding → the view, with no extra query in the controller (`:40-48`).

No events, jobs or transactions are involved.

```mermaid
sequenceDiagram
    actor Staff
    participant MW as web + EnsureUserIsActive + auth
    participant Gate as can:toggle-subscriber
    participant FR as Form Request
    participant C as SubscriberController
    participant S as SubscriberService
    participant M as Subscriber (subscribers table)
    Staff->>MW: GET /subscribers?search=&status=
    MW->>FR: IndexSubscriberRequest
    FR-->>Staff: invalid filter: redirect subscribers.index
    FR->>C: index(validated filters)
    C->>S: paginate($filters)
    S->>M: count + select (LIKE name / phone, is_active)
    C-->>Staff: view subscribers.index
    Staff->>MW: POST /subscribers or PUT /subscribers/{id}
    MW->>FR: Store/UpdateSubscriberRequest (normalizePhone, rules)
    FR->>C: store / update
    C->>S: create / update
    S->>M: insert / update
    C-->>Staff: redirect subscribers.index + success flash
    Staff->>MW: PATCH /subscribers/{id}/deactivate (or activate)
    MW->>Gate: Admin only (else 403)
    Gate->>FR: ToggleSubscriberRequest (re-checks Gate)
    FR->>C: deactivate / activate
    C->>S: deactivate / activate
    S->>M: update is_active
    C-->>Staff: redirect subscribers.show + success flash
```

## 5. Affected features

| Feature (`docs/FEATURE.md`) | Effect | Regression risk |
|---|---|---|
| Subscribers (C.8) | New | — (covered by the 4 test files) |
| User Accounts (C.4) | Uses `auth`, `EnsureUserIsActive` and the `toggle-subscriber` Gate; no change to them | Low: the Gate definitions are unchanged |
| Staff Management (C.7) | Shares the navigation menu, where a new link was added | Low: the `@can('manage-staff')` Staff link is unchanged |
| Shared layouts (D) | `layouts/navigation.blade.php` gained one link per menu | Low |

The full suite passed after the change (see §7).

## 6. Implementation guide

- **Layers:** route → middleware → Form Request → thin controller → service → Eloquent model → Blade view, following the Staff module and the coding-agent templates.
- **Phone normalization:** `Subscriber::normalizePhone()` (`app/Models/Subscriber.php:28-31`) strips whitespace, `-`, `.`, `(`, `)` and keeps a leading `+`. The Store and Update requests call it in `prepareForValidation()`, so the format rule (`regex:/^\+?[0-9]{7,15}$/`) and the unique check run on the stored form. `0791-234 567` and `0791234567` are therefore duplicates.
- **Search:** `SubscriberService::paginate()` (`app/Services/SubscriberService.php:16-42`):
  - the name uses `lower(full_name) like ? escape '!'`, with `!`, `%` and `_` escaped in the user's term;
  - the phone is matched with `LIKE` on the normalized term, only when that term is digits with an optional leading `+`;
  - the status filter maps `active` / `inactive` to `is_active`;
  - results are `latest('id')`, 30 per page, with `withQueryString()` so pagination keeps the filters;
  - only `id`, `full_name`, `phone`, `email`, `is_active` are selected.
- **Mass assignment:** `is_active` isn't fillable. The service sets it explicitly in `create()`, `activate()` and `deactivate()`.
- **Authorization:**
  - Index, Store and Update `authorize()` return `true`: both roles may use them, and `auth` protects the routes.
  - `toggle-subscriber` (Admin only) is enforced by the route `can:` middleware and by `ToggleSubscriberRequest::authorize()`. `@can('toggle-subscriber')` in `resources/views/subscribers/show.blade.php:13-29` only hides the buttons.
- **Template deviation:** activate / deactivate redirect to `subscribers.show` rather than the index, because their buttons live on the detail page.
- **Invalid filters:** `IndexSubscriberRequest::$redirectRoute` sends invalid query strings back to a clean `subscribers.index`, so the page can't redirect back to itself.
- **Defaults confirmed by the owner (2026-12-08):**
  - phone 7–15 digits with an optional leading `+`;
  - notes max 2000 characters;
  - email is trimmed and lowercased before validation, not rejected (changed 2026-12-08 at the owner's request; `StoreSubscriberRequest`/`UpdateSubscriberRequest::prepareForValidation()`);
  - inactive subscribers remain editable.
- **Extending:** Phases 3 and 4 fill the "Subscriptions" and "Payments" sections on the detail page (`resources/views/subscribers/show.blade.php:72`, `:77`) and add the relationships to `Subscriber`.

## 7. Debugging guide

- **Routes:** `php artisan route:list --except-vendor --path=subscribers` should list 8 routes and no `destroy`.
- **Tests:**
  - `vendor/bin/phpunit --filter=Subscriber`;
  - `vendor/bin/phpunit tests/Feature/Subscriber tests/Feature/Database/SubscribersTableTest.php tests/Unit/Subscriber` → `{"result":"passed","tests":65,"passed":65,"assertions":282}`;
  - `vendor/bin/phpunit` (full suite) → `{"result":"passed","tests":142,"passed":142,"assertions":506}`.
- **Logs:** `storage/logs/laravel.log`.
- **Common errors:**
  - **403 on activate / deactivate** for an Employee: expected (`toggle-subscriber` is Admin only).
  - **"The phone has already been taken"** for a number entered with a different format: expected, because the phone is normalized before the unique check.
  - **`UniqueConstraintViolationException` (500)** on two concurrent identical submissions: both can pass validation, and then the database unique index rejects the second. Rare; not handled.
  - **Search results differ between tests and production:** tests run on SQLite, where `lower()` folds ASCII only. Tests use ASCII names. PostgreSQL behaviour (non-ASCII case folding, `LIKE ... ESCAPE`) is not verified.
- **Other self-checks run:** `vendor/bin/pint` on the changed PHP files and the test files → passed (one line-ending fix in the tests); `npm run build` → built OK.

## 8. User guide

Everyone in this section must be signed in as staff (Admin or Employee) unless stated otherwise.

1. **List:** click **Subscribers** in the top menu (`/subscribers`). Type a name or phone in the search box, choose a status (All / Active / Inactive), then click **Search**. **Reset** clears the filters.
2. **Add:** click **Add subscriber** (`/subscribers/create`), fill in the full name and phone (email and notes are optional) and save. You return to the list with "Subscriber Created Successfully".
3. **View:** click a subscriber's name or **View** in the list (`/subscribers/{id}`).
4. **Edit:** click **Edit** on the list or the detail page (`/subscribers/{id}/edit`) and save. You return to the list with "Subscriber Updated Successfully".
5. **Activate / deactivate (Admin only):** on the detail page, click **Deactivate** or **Activate** and confirm the dialog. You stay on the detail page with "Subscriber Deactivated Successfully" / "Subscriber Activated Successfully". Employees don't see these buttons.

Subscribers can't be deleted.

## 9. Tasks / tickets

- [x] SM-101 to SM-104: subscribers table, model, factory, service, Form Requests, controller, views, routes and menu link.
- [x] Security review: Secure, no findings.
- [x] Code review: Approve, 4 Low findings:
  - [x] (1) `docs/ARCHITECTURE.md` §2 tree was stale: fixed.
  - [x] (2) `docs/FEATURE.md` C.4 reserved-Gate list was stale: fixed.
  - [x] (3) `docs/FEATURE.md` C.8 test paths: fixed after the tests existed.
  - [x] (4) SQLite `lower()` folds ASCII only: no code change; tests use ASCII names. PostgreSQL behaviour is still unverified (see below).
- [x] Tests: 4 test files, 65 tests passing; full suite 142 passing.
- [x] Local performance check (see the performance report): `GET /subscribers` median 77.9 ms / P95 102 ms with 5,000 subscribers, no N+1; 5 RPS stable.
- [x] Owner confirmed the 4 defaults in §6; email is now lowercased instead of rejected (test `test_email_is_stored_lowercase_on_create_and_update`).
- [ ] Run the tests and search against PostgreSQL once the local PostgreSQL database is set up.
- [ ] 200 RPS load test on staging (needs approval, a load tool such as k6, and a staging environment).
- [ ] Performance F1 (Low): ensure gzip on the production web server for the 88 KB index page; markup slimming is optional.
- [ ] Performance F2 (Low): `LIKE '%term%'` is a full scan; measure on PostgreSQL before considering `pg_trgm`.
- [ ] Decide whether to handle the rare concurrent-duplicate 500 (`UniqueConstraintViolationException`).
- [ ] Phases 3 and 4 fill the Subscriptions and Payments sections.
