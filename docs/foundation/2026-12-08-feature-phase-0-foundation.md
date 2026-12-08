# Phase 0 Foundation: staff login, roles, Gates and staff management

- **Date:** 2026-12-08
- **Type:** feature
- **Performance report:** [`2026-12-08-performance-phase-0-foundation.md`](2026-12-08-performance-phase-0-foundation.md) (not duplicated here)

## 1. Description

**Requested:** Phase 0 of the membership roadmap (`docs/plan/ROADMAP.md`): a staff-only login, Admin/Employee roles with native Gates, Admin-run staff management, and a seeded first Admin.

**Delivered:**
- **Breeze v2.4** (Blade, PHPUnit, no dark mode, no Vue), installed with the owner's approval. Login is for staff only.
- **Registration closed.** The register routes, `RegisteredUserController` and `auth/register.blade.php` were deleted. The welcome page's register link is guarded by `Route::has('register')`, so it no longer renders.
- **Profile self-delete removed** (justified supporting change): `profile.destroy`, `ProfileController::destroy()`, `profile/partials/delete-user-form.blade.php` and its include. Otherwise any user, including the only Admin, could delete their own account and bypass Admin-run staff management. `DELETE /profile` now returns 405.
- **`users.role`** (enum `admin`/`employee`, default `employee`) and **`users.is_active`** (boolean, default `true`), the `App\Enums\UserRole` enum, the User casts and `isAdmin()`. `role` and `is_active` are **not** fillable. `UserFactory` states: `admin()`, `employee()`, `inactive()`.
- **6 Admin-only Gates:** `manage-staff`, `manage-plans`, `toggle-subscriber`, `cancel-subscription`, `void-payment`, `view-payment-totals`.
- **Inactive users:** they can't log in (generic `auth.failed` error), and users who are already logged in when they're deactivated are logged out on their next request by the `EnsureUserIsActive` middleware in the `web` group.
- **Staff management** (Admin): list, create an employee, deactivate an employee.
- **`AdminSeeder`:** seeds the first Admin from `ADMIN_*` environment values.
- **Tailwind 4 kept.** Breeze's installer downgraded Tailwind to v3; on the owner's decision it was restored to v4, and the Breeze views were adapted.

**Status:** Completed with warnings. The 200 RPS load test and PostgreSQL are not verified, and Low review and performance findings are recorded (§9).

## 2. Edited files

**Modified (tracked):**
- `.env.example`: empty `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` keys (`.env.example:67-69`).
- `app/Models/User.php`: `role` → `UserRole` and `is_active` → boolean casts; `isAdmin()` (`app/Models/User.php:31-39`). The fillable list is unchanged.
- `app/Providers/AppServiceProvider.php`: the 6 Gates (`app/Providers/AppServiceProvider.php:24-29`).
- `bootstrap/app.php`: appends `EnsureUserIsActive` to the `web` group (`bootstrap/app.php:16`).
- `composer.json`, `composer.lock`: `laravel/breeze` `^2.4` (dev).
- `config/auth.php`: new `seed_admin` key (`config/auth.php:127-131`).
- `database/factories/UserFactory.php`: `role`/`is_active` defaults; `admin()`, `employee()`, `inactive()` states.
- `database/seeders/DatabaseSeeder.php`: only calls `AdminSeeder`; the "Test User" with a known password was removed.
- `package.json`: Tailwind 4 stack (`tailwindcss`, `@tailwindcss/vite`, `@tailwindcss/forms`, `alpinejs`); `autoprefixer`/`postcss` removed.
- `resources/css/app.css`: Tailwind v4 syntax with `@plugin '@tailwindcss/forms'` and `@source '../views'`.
- `resources/js/app.js`: starts Alpine.
- `routes/web.php`: dashboard, profile (`edit`, `update` only) and staff routes, plus `require auth.php`.

**New, hand-written:**
- `app/Enums/UserRole.php`: `Admin = 'admin'`, `Employee = 'employee'`.
- `app/Http/Middleware/EnsureUserIsActive.php`: logs out inactive users.
- `app/Services/StaffService.php`: `paginate()`, `create()`, `deactivate()`.
- `app/Http/Controllers/StaffController.php`: a thin controller (`index`, `create`, `store`, `deactivate`).
- `app/Http/Requests/Staff/StoreStaffRequest.php`: gate re-check and rules for name, email and password.
- `app/Http/Requests/Staff/DeactivateStaffRequest.php`: the gate, an Employee target, and not yourself.
- `resources/views/staff/index.blade.php`, `resources/views/staff/create.blade.php`.
- `database/migrations/2026_12_08_000000_add_role_and_is_active_to_users_table.php`.
- `database/seeders/AdminSeeder.php`.

**New, Breeze-generated (some hand-edited):**
- `app/Http/Controllers/Auth/*` (8 controllers), `app/Http/Controllers/ProfileController.php` (`destroy()` removed).
- `app/Http/Requests/Auth/LoginRequest.php` (`is_active => true` added to the attempt), `app/Http/Requests/ProfileUpdateRequest.php`.
- `app/View/Components/AppLayout.php`, `app/View/Components/GuestLayout.php`.
- `routes/auth.php` (register routes removed).
- Views:
  - `resources/views/auth/*` (5 views), `resources/views/components/*` (13 components), `resources/views/dashboard.blade.php`;
  - `resources/views/layouts/{app,guest,navigation}.blade.php`;
  - `resources/views/profile/edit.blade.php`, `resources/views/profile/partials/{update-password-form,update-profile-information-form}.blade.php`.
  - Tailwind v3 class names were renamed in 17 Blade files (`shadow-sm`→`shadow-xs`, `shadow`→`shadow-sm`, `rounded`→`rounded-sm`, `outline-none`→`outline-hidden`, `ring-opacity-5`→`ring-black/5`). The Figtree `<link>` tags in `layouts/app` and `layouts/guest` were replaced by `@fonts`.
- `package-lock.json`.

**Deleted (generated by Breeze, then removed):** `app/Http/Controllers/Auth/RegisteredUserController.php`, `resources/views/auth/register.blade.php`, `resources/views/profile/partials/delete-user-form.blade.php`, `tailwind.config.js`, `postcss.config.js`.

**Tests:**
- New: `tests/Feature/Auth/EnsureUserIsActiveTest.php`, `tests/Feature/Auth/GatesTest.php`, `tests/Feature/Staff/StaffManagementTest.php`, `tests/Feature/Database/AdminSeederTest.php`, `tests/Feature/Database/UserRoleColumnsTest.php`.
- Rewritten: `tests/Feature/Auth/RegistrationTest.php` (404 for `GET` and `POST /register`).
- Updated:
  - `tests/Feature/ProfileTest.php`: the delete tests were removed; `DELETE /profile` → 405; `PATCH` ignores `role`/`is_active`.
  - `tests/Feature/Auth/AuthenticationTest.php`: an inactive login fails with the generic error; an admin logs in; guests are redirected from `/dashboard`, `/profile`, `/staff` and `/staff/create`.
- The other Breeze Auth tests are kept as generated.

**Docs:** this report, the performance report, `docs/FEATURE.md` (C.4 updated, C.7 Staff Management added) and `docs/ARCHITECTURE.md` (status statements updated).

## 3. Relevant files

- `vite.config.js`: unchanged; identical to HEAD after the Tailwind restore.
- `resources/views/welcome.blade.php`: unchanged; its register link is hidden by `Route::has('register')` (`resources/views/welcome.blade.php:39`).
- `database/migrations/0001_01_01_000000_create_users_table.php`: the base `users` table the new migration extends.
- `phpunit.xml`: tests run on in-memory SQLite, not PostgreSQL.
- `docs/plan/SRS.md`, `docs/plan/ROADMAP.md`: the source of the roles (D-11), the Breeze decision (D-14) and the Phase 0 scope.

## 4. Calls and call workflow

**Routes** (`routes/web.php:20-23`, all `['auth', 'can:manage-staff']` plus the `web` group):

| Method | URI | Name | Handler |
|---|---|---|---|
| GET | `/staff` | `staff.index` | `StaffController@index` → `StaffService::paginate()` (5 per page, newest first) |
| GET | `/staff/create` | `staff.create` | `StaffController@create` |
| POST | `/staff` | `staff.store` | `StoreStaffRequest` → `StaffController@store` → `StaffService::create()` |
| PATCH | `/staff/{user}/deactivate` | `staff.deactivate` | `DeactivateStaffRequest` → `StaffController@deactivate` → `StaffService::deactivate()` |

The auth routes come from `routes/auth.php` (login, logout, password reset, email verification, password confirm and update). `dashboard` is `['auth', 'verified']` (`routes/web.php:11-13`). `profile.edit` and `profile.update` are `auth` (`routes/web.php:15-18`).

**Every web request:** `web` group → `EnsureUserIsActive` (`app/Http/Middleware/EnsureUserIsActive.php:12-25`). If the session user is inactive, it logs out, invalidates the session, regenerates the CSRF token and redirects to `login` with the status "Your account is inactive.". It uses the user already resolved for the request, so it adds no queries.

**Login:** `POST /login` → `LoginRequest::authenticate()` → `Auth::attempt([email, password, 'is_active' => true])` (`app/Http/Requests/Auth/LoginRequest.php:45`) → a generic `auth.failed` on failure.

**Create employee:**

```mermaid
sequenceDiagram
    actor Admin
    participant MW as web group + EnsureUserIsActive
    participant Auth as auth + can:manage-staff
    participant FR as StoreStaffRequest
    participant C as StaffController@store
    participant S as StaffService::create
    participant DB as users table
    Admin->>MW: POST /staff (name, email, password, password_confirmation)
    MW->>Auth: active user
    Auth-->>Admin: 403 if not Admin / redirect to login if guest
    Auth->>FR: authorize() = can('manage-staff'), rules()
    FR-->>Admin: redirect back with errors if invalid
    FR->>C: validated()
    C->>S: create(data)
    S->>DB: INSERT (role = employee, is_active = true, hashed password)
    C-->>Admin: redirect staff.index + success "Employee Created Successfully"
```

**Deactivate:** `PATCH /staff/{user}/deactivate` → `DeactivateStaffRequest::authorize()` (`app/Http/Requests/Staff/DeactivateStaffRequest.php:11-19`: `manage-staff`, the target is an Employee, the target isn't yourself, else 403) → `StaffService::deactivate()` (`app/Services/StaffService.php:34-40`) → redirect to `staff.index` with "Employee Deactivated Successfully". The deactivated user is logged out on their next request.

## 5. Affected features

Names as in `docs/FEATURE.md`.

| Feature | Effect | Regression risk |
|---|---|---|
| User Accounts (C.4) | Now has Breeze auth, `role`/`is_active`, Gates, the inactive block and the seeder | Medium: every login and session passes through the new middleware and login check |
| Staff Management (C.7, new) | New module | Low to Medium: covered by `StaffManagementTest` |
| Welcome Page (C.1) | The Log in / Dashboard links now render; Register stays hidden | Low |
| Database-Backed Sessions (C.5) | Sessions are now used by auth; one session write per request (perf finding P-1) | Low |
| Shared components (D) | New layout, Blade components, a `web`-group middleware and Gates used by all later phases | Medium: shared by all future modules |

## 6. Implementation guide

- **Roles:** `users.role` holds the `UserRole` enum (`app/Enums/UserRole.php`); compare with `UserRole::Admin`, never strings (`app/Models/User.php:36-39`). The migration lists literal values (`database/migrations/2026_12_08_000000_add_role_and_is_active_to_users_table.php:12-13`).
- **Mass-assignment safety:** `role` and `is_active` are not in `#[Fillable]`, so `StaffService::create()` sets them explicitly (`app/Services/StaffService.php:24-32`). The role never comes from input, and `PATCH /profile` can't change it.
- **Gates:** all 6 are Admin-only (`app/Providers/AppServiceProvider.php:24-29`). Later phases use the remaining 5. Enforcement: the `can:` route middleware, plus a re-check in each Form Request's `authorize()`. `@can` in Blade is for display only (`resources/views/layouts/navigation.blade.php:18`, `:78`).
- **Deactivate rule:** enforced in `DeactivateStaffRequest`. The same condition in `resources/views/staff/index.blade.php:47` only hides the button (kept on purpose, display only).
- **Why a `web`-group middleware for inactive users:** it covers existing sessions and remember-me cookies on every current and future web route without having to remember to add it per route. The performance test measured 0 extra queries.
- **Service:** single writes, so no transaction. Pagination is `PER_PAGE = 5`, `latest('id')`, and selects only the columns the list shows (`app/Services/StaffService.php:13-19`).
- **Views:** Breeze `layouts/app.blade.php` is the single layout. It shows the `success` flash with `role="status"` (`resources/views/layouts/app.blade.php:31-34`). Validation errors use `x-input-error`. The Deactivate button has an sr-only employee name and a `confirm(@js(...))` dialog. The empty state checks `$users->total()`.
- **Seeder:** `AdminSeeder` reads `config('auth.seed_admin')` (`database/seeders/AdminSeeder.php:17`). It throws on missing keys, an invalid email, or a password that fails `Password::defaults()` (`:29-39`); it lowercases the email (`:41`); it's idempotent (`:43-47`). The password is hashed by the model cast.
- **Frontend:** Tailwind 4.3.5 through `@tailwindcss/vite`, `@tailwindcss/forms` via `@plugin`, and Alpine in `resources/js/app.js`. Fonts are self-hosted through `@fonts`, with no third-party font request.
- **Extending:** follow the Staff module for new modules (controller → Form Request with a gate check → service → view). Add a new ability as a Gate in `AppServiceProvider::boot()`.

## 7. Debugging guide

- **Routes:** `php artisan route:list --except-vendor --path=staff` should show 4 routes; `--path=register` should show none.
- **Tests:**
  - `vendor/bin/phpunit --filter=StaffManagementTest`
  - `vendor/bin/phpunit --filter=GatesTest`
  - `vendor/bin/phpunit --filter=EnsureUserIsActiveTest`
  - `vendor/bin/phpunit --filter=AdminSeederTest`
- **403 on staff routes:** either the user isn't an Admin (the `can:manage-staff` middleware), or, on deactivate, the target is an Admin or yourself (`DeactivateStaffRequest`).
- **A user is suddenly sent to `/login` with "Your account is inactive.":** their `is_active` is `false`, and `EnsureUserIsActive` logged them out. That's expected behavior.
- **A login fails with "These credentials do not match our records." although the password is correct:** check `is_active`. Inactive users get the generic error on purpose.
- **Seeder errors (`RuntimeException`):**
  - `AdminSeeder: missing environment variables: ADMIN_NAME, ADMIN_EMAIL, ADMIN_PASSWORD.` (lists only the missing ones)
  - `AdminSeeder: ADMIN_EMAIL is not a valid email address.`
  - `AdminSeeder: ADMIN_PASSWORD does not meet the password policy.`
  - Warning (not an error): `a user with the configured admin email already exists; no changes made.`
- **`ADMIN_*` values seem ignored:** the config is cached. Run `php artisan config:clear` (or rebuild it with `config:cache`).
- **Styles look wrong:** run `npm run build`. The CSS header should say `tailwindcss v4.3.5`.
- **Logs:** `storage/logs/laravel.log`.

## 8. User guide

1. **First Admin:** set `ADMIN_NAME`, `ADMIN_EMAIL` and `ADMIN_PASSWORD` in `.env`, then run `php artisan migrate` and `php artisan db:seed`. Blank `ADMIN_PASSWORD` afterwards in deployed environments, and change the password from the profile page.
2. **Log in** at `/login`. There's no self-registration; accounts are created by an Admin.
3. **Admin:** open **Staff** in the menu (`/staff`) to see all staff, 5 per page, newest first.
4. **Add employee** (`/staff/create`): name, email, password and confirmation. The new account is an active Employee. Message: "Employee Created Successfully".
5. **Deactivate:** the **Deactivate** button on an active Employee's row asks for confirmation. Message: "Employee Deactivated Successfully". Admins and your own row have no button.
6. **Employees** see no Staff link, and get a 403 if they type `/staff`.
7. **Deactivated users** can't log in (generic error), and any open session is logged out with "Your account is inactive.".
8. **Profile** (`/profile`): update your name and email, and change your password. Account self-deletion isn't available.

## 9. Tasks / tickets

**Done:**
- [x] Breeze (Blade) installed with the owner's approval; registration closed
- [x] Profile self-delete removed (`DELETE /profile` → 405)
- [x] `users.role` / `users.is_active` migration, the `UserRole` enum, casts, `isAdmin()`, factory states
- [x] 6 Admin-only Gates
- [x] Inactive login block, and forced logout of active sessions (`EnsureUserIsActive`)
- [x] Staff management: list, create employee, deactivate
- [x] `AdminSeeder` with validation; the "Test User" seed removed
- [x] Tailwind 4 restored after the Breeze downgrade; v3 classes renamed; self-hosted fonts
- [x] Code review: Approved with comments (7 Low). 5 fixed; 2 recorded (the Blade display rule is kept, and ARCHITECTURE.md is now updated)
- [x] Security review: 2 Low. Seeder password policy fixed; the cached-config `ADMIN_PASSWORD` risk accepted and documented. Re-review: Secure
- [x] Tests: `vendor/bin/phpunit` → `tests: 76, passed: 76, assertions: 219, failures: 0`
- [x] `vendor/bin/pint` passed; `npm run build` → "✓ built in 2.64s"
- [x] Local performance check: Partially Measured (see the performance report)

**Remaining:**
- [ ] Reactivate an employee
- [ ] Add or promote an Admin
- [ ] Edit staff
- [ ] 200 RPS load test on staging with k6 (needs the owner's approval)
- [ ] Run the migration and seeder on PostgreSQL (the enum `CHECK` and timings are unverified)
- [ ] Local setup: set `ADMIN_*` in `.env`, create the pgsql database, `php artisan migrate`, `php artisan db:seed`
- [ ] Blank `ADMIN_PASSWORD` after the first seed in deployed environments
- [ ] Optional: serve woff2 only (perf P-2)
- [ ] Visual QA of the Breeze pages on Tailwind v4 (placeholder colour and button cursor defaults changed in v4; left as is)
- [ ] Decide on the `verified` middleware on the dashboard: it has no effect, because `User` doesn't implement `MustVerifyEmail`
- [ ] Known Low perf findings: P-1 session write on every request (database driver), P-3 bcrypt about 778 ms per hash (expected)
