# Feature Documentation — Space Management System

> Generated on 2026-12-08 by reading the source at commit `e011315`. Each statement was checked against the code, `php artisan route:list` or `composer.lock`, unless the text says otherwise.
>
> **Key finding:** the repository is still the stock `laravel/laravel` skeleton. **No space-management business features are implemented yet.** This document covers what the scaffold actually provides, so future work can start from an accurate baseline.
>
> **Updated 2026-12-08 (Phase 0 Foundation):** Breeze staff login, roles and Gates, and Staff Management were added. Report: [`docs/foundation/2026-12-08-feature-phase-0-foundation.md`](foundation/2026-12-08-feature-phase-0-foundation.md).

---

## A. Project Overview

| Topic | Details |
|---|---|
| Purpose | Space Management System (taken from `CLAUDE.md`). The business domain is not implemented yet. |
| Backend | PHP `^8.3` (8.4.27 on the dev machine), Laravel `^13.17` (locked to v13.45.0) |
| Architecture | Laravel 11+ slim application structure: routing, middleware and exception handling are configured in `bootstrap/app.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`. |
| Database | PostgreSQL is the target (`CLAUDE.md`, `.env.example`). Tests use in-memory SQLite (`phpunit.xml`). |
| Frontend | Blade + Vite `^8` + Tailwind CSS `^4` (through `@tailwindcss/vite`, with `@tailwindcss/forms`). `resources/js/app.js` starts Alpine.js. |
| Testing | PHPUnit `^12.5` (locked to 12.5.47). Pest is not installed. |
| Important dependencies | `laravel/tinker`; dev: `laravel/breeze` (Blade stack), `laravel/pint`, `laravel/pail`, `laravel/pao`, `fakerphp/faker`, `mockery/mockery`, `nunomaduro/collision` |

---

## B. Feature Inventory

| Feature | Description | Status | Main Files |
|---|---|---|---|
| Root redirect | `/` redirects to the staff login page (no public landing page) | Implemented | `routes/web.php` |
| Health check | Framework endpoint that reports whether the app boots | Implemented (framework) | `bootstrap/app.php` |
| Private file serving / upload via signed URLs | Framework routes for the `local` disk, enabled by `'serve' => true` | Implemented (framework, unused by app code) | `config/filesystems.php` |
| User accounts | Breeze staff login (no registration), profile, `role` / `is_active`, Admin-only Gates, inactive-user block, `AdminSeeder` | Implemented | `app/Models/User.php`, `routes/auth.php`, `app/Http/Middleware/EnsureUserIsActive.php`, `app/Providers/AppServiceProvider.php` |
| Staff management | Admin lists staff, creates employees, deactivates and reactivates employees, deletes and restores employees (soft delete) | Implemented (no edit or admin promotion) | `app/Http/Controllers/StaffController.php`, `app/Services/StaffService.php`, `resources/views/staff/*` |
| Subscribers | Staff list (search by name or phone, filter by status), add, view and edit subscribers; Admin activates / deactivates, deletes and restores (soft delete, with the subscriber's records) | Implemented | `app/Http/Controllers/SubscriberController.php`, `app/Services/SubscriberService.php`, `app/Models/Subscriber.php`, `resources/views/subscribers/*` |
| Interface language | Arabic (default, right-to-left) and English for every page and message; a switch in the top bar and on the sign-in pages, remembered in a cookie | Implemented | `app/Http/Middleware/SetLocale.php`, `app/Http/Controllers/LocaleController.php`, `lang/ar.json`, `lang/ar/*.php`, `resources/views/components/locale-switch.blade.php` |
| Plans | All staff list (filter by status) and view plans; Admin adds, edits, activates / deactivates, deletes and restores (soft delete) | Implemented | `app/Http/Controllers/PlanController.php`, `app/Services/PlanService.php`, `app/Models/Plan.php`, `resources/views/plans/*` |
| Subscriptions | Staff add a subscription for a subscriber (plan + start date, price copied from the plan); lists of subscriptions ending within 7 days and expired; Admin cancels; a daily command activates and expires them; freeze and renewal | Implemented | `app/Http/Controllers/SubscriptionController.php`, `app/Services/SubscriptionService.php`, `app/Models/Subscription.php`, `app/Enums/SubscriptionStatus.php`, `app/Console/Commands/UpdateSubscriptionStatuses.php`, `resources/views/subscriptions/*` |
| Payments | Staff record manual payments (full or partial) on the subscriber page; a fully paid pending subscription becomes active or scheduled; Admin voids a payment with a reason; one payment can be collected over the subscriber's whole balance (oldest first); "Has remaining balance" list | Implemented | `app/Http/Controllers/PaymentController.php`, `app/Services/PaymentService.php`, `app/Models/Payment.php`, `app/Enums/{PaymentMethod,PaymentStatus}.php`, `resources/views/subscribers/partials/payments.blade.php` |
| Dashboard | Counts for all staff (subscribers; pending-payment, active, frozen, expired and near-expiry subscriptions), each linking to its list; Admin only: confirmed payments in a date range (total, count, by method) and the total still owed | Implemented | `app/Http/Controllers/DashboardController.php`, `app/Services/DashboardService.php`, `app/Http/Requests/Dashboard/IndexDashboardRequest.php`, `resources/views/dashboard.blade.php` |
| Database-backed sessions, cache and queue | Tables and config so sessions, cache and queued jobs use the database | Implemented (infrastructure only) | `database/migrations/*`, `config/session.php`, `config/cache.php`, `config/queue.php` |
| `inspire` console command | Artisan command that prints a quote | Implemented (stock) | `routes/console.php` |
| Space management domain | Spaces, bookings, etc. | Not implemented (no code, routes, models or tables) | — |

No features are marked **Planned**: the project names none explicitly beyond its title.

---

## C. Detailed Feature Documentation

### C.1 Root Redirect

**1. Description**
The app has no public landing page. `GET /` redirects to `/login`. A signed-in user is then sent on to `/dashboard` by the login route's `guest` middleware. The stock Laravel welcome page (`resources/views/welcome.blade.php`) was deleted on 2026-12-08.

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `/` | Not named | `Route::redirect('/', '/login')` (302) | `web` group |

**3. Related Files**
- Routes: `routes/web.php`.
- Views: none (the login page is `resources/views/auth/login.blade.php`, see C.4).
- Tests: `tests/Feature/ExampleTest.php`.

**4. Database** — None.

**5. Technical Stack** — Laravel routing only.

**6. Workflow**
Guest: `GET /` → 302 `/login` → login page. Signed-in user: `GET /` → 302 `/login` → `guest` middleware → 302 `/dashboard`.

**7. Dependencies** — The `login` route (Breeze, C.4) and the `guest` middleware's redirect to the dashboard.

**8. Tests** — `tests/Feature/ExampleTest.php`: guests are redirected to `/login` and see the sign-in page; signed-in users end on the dashboard.

### C.2 Health Check

**1. Description** — A framework-provided endpoint, registered through `->withRouting(health: '/up')` in `bootstrap/app.php`. It returns a simple page when the application boots without errors. Meant for uptime monitors and load balancers.

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `/up` | Not named | `Illuminate\Foundation` (framework closure) | Not found in app code (framework-defined) |

**3. Related Files** — `bootstrap/app.php`. No app controllers, views or tests.

**4. Database** — None.

**5. Technical Stack** — Laravel framework only.

**6. Workflow** — `GET /up` → framework health route → the app boots → 200 response (500 if booting fails).

**7. Dependencies** — None.

**8. Tests** — None.

---

### C.3 Private File Serving / Upload via Signed URLs

**1. Description** — Because the `local` disk in `config/filesystems.php` has `'serve' => true`, the framework registers routes that serve files from `storage/app/private` and accept uploads to it. Both handlers (`Illuminate\Filesystem\ServeFile`, `Illuminate\Filesystem\ReceiveFile`) reject requests without a valid signature. **No application code creates signed URLs or uses these routes.**

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `storage/{path}` | `storage.local` | `Illuminate\Filesystem\ServeFile` (framework) | Not found in app code (signature checked inside the handler) |
| PUT | `storage/{path}` | `storage.local.upload` | `Illuminate\Filesystem\ReceiveFile` (framework) | Not found in app code (signature checked inside the handler) |

**3. Related Files** — `config/filesystems.php` (`local` disk: root `storage_path('app/private')`, `serve => true`; `public` disk and the `public/storage` symlink definition).

**4. Database** — None.

**5. Technical Stack** — Laravel Filesystem (Flysystem). The `s3` disk is configured but unused, so the AWS variables are only needed if it is ever used.

**6. Workflow** — Signed URL request → framework route → signature check (403 if invalid) → file streamed from, or written to, `storage/app/private`.

**7. Dependencies** — `APP_KEY` (used to sign URLs).

**8. Tests** — None.

---

### C.4 User Accounts

**1. Description** — Staff-only authentication through **Laravel Breeze** (Blade stack), on the `web` session guard. Login, logout, password reset, email verification, password confirmation, profile edit and password change exist. **Registration is closed** (no register routes) and **profile self-delete was removed** (`DELETE /profile` → 405). Users have a `role` (`UserRole` enum: `admin`, `employee`) and an `is_active` flag. Six Admin-only Gates are defined. Inactive users can't log in, and an inactive user who still has a session is logged out on the next request. `User` uses `SoftDeletes` (2026-12-09, D-38…D-41): a deleted user can't log in (the Eloquent user provider skips deleted rows, so the generic `auth.failed` error is shown) and a deleted user's open session ends, because the session user no longer resolves. Their name stays on the records they made (the `recorder`, `voider`, `performer` and `unfrozenBy` relations use `withTrashed()`). The first Admin is created by `AdminSeeder`. The `MustVerifyEmail` interface is still commented out in the model.

**2. Routes** — From `routes/auth.php` and `routes/web.php`:

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `login` | `login` | `Auth\AuthenticatedSessionController@create` | `web`, `guest` |
| POST | `login` | — | `Auth\AuthenticatedSessionController@store` | `web`, `guest` |
| GET, HEAD | `forgot-password` | `password.request` | `Auth\PasswordResetLinkController@create` | `web`, `guest` |
| POST | `forgot-password` | `password.email` | `Auth\PasswordResetLinkController@store` | `web`, `guest` |
| GET, HEAD | `reset-password/{token}` | `password.reset` | `Auth\NewPasswordController@create` | `web`, `guest` |
| POST | `reset-password` | `password.store` | `Auth\NewPasswordController@store` | `web`, `guest` |
| GET, HEAD | `verify-email` | `verification.notice` | `Auth\EmailVerificationPromptController` | `web`, `auth` |
| GET, HEAD | `verify-email/{id}/{hash}` | `verification.verify` | `Auth\VerifyEmailController` | `web`, `auth`, `signed`, `throttle:6,1` |
| POST | `email/verification-notification` | `verification.send` | `Auth\EmailVerificationNotificationController@store` | `web`, `auth`, `throttle:6,1` |
| GET, HEAD | `confirm-password` | `password.confirm` | `Auth\ConfirmablePasswordController@show` | `web`, `auth` |
| POST | `confirm-password` | — | `Auth\ConfirmablePasswordController@store` | `web`, `auth` |
| PUT | `password` | `password.update` | `Auth\PasswordController@update` | `web`, `auth` |
| POST | `logout` | `logout` | `Auth\AuthenticatedSessionController@destroy` | `web`, `auth` |
| GET, HEAD | `dashboard` | `dashboard` | `DashboardController@index` (see C.13) | `web`, `auth`, `verified` |
| GET, HEAD | `profile` | `profile.edit` | `ProfileController@edit` | `web`, `auth` |
| PATCH | `profile` | `profile.update` | `ProfileController@update` | `web`, `auth` |

**3. Related Files**
- Models: `app/Models/User.php` — `#[Fillable(['name', 'email', 'password'])]` (`role` and `is_active` are **not** fillable); `#[Hidden(['password', 'remember_token'])]`; casts `email_verified_at` (datetime), `password` (hashed), `role` (`UserRole`), `is_active` (boolean); `isAdmin()`.
- Enums: `app/Enums/UserRole.php` (`Admin = 'admin'`, `Employee = 'employee'`).
- Controllers: `app/Http/Controllers/Auth/*` (8 Breeze controllers), `app/Http/Controllers/ProfileController.php` (`edit`, `update`; `update` saves name and email, then the photo through `app/Services/UserPhotoService.php`).
- Requests: `app/Http/Requests/Auth/LoginRequest.php` (attempts with `is_active => true`, so an inactive user gets the generic `auth.failed` error), `app/Http/Requests/ProfileUpdateRequest.php` (`photo`: optional JPG/PNG/WebP image, max 2 MB and 4000x4000 px, SVG refused; `remove_photo` boolean).
- **Profile photo (2026-12-09):** each staff member uploads their own photo on the profile page. `UserPhotoService` re-encodes it with GD (hidden metadata such as EXIF GPS location and PNG text chunks is dropped; a JPEG's EXIF orientation is applied first) and stores it on the `public` disk under `users/photos/` with a random name (`storage/app/public`, served through the `public/storage` link from `php artisan storage:link`), saves `users.photo_path`, and deletes the old file after the new path is saved; "Remove photo" deletes it. `User::photoUrl()` / `initial()`; `resources/views/components/user-avatar.blade.php` shows the photo or the first letter of the name in the menu (desktop and mobile), the staff list and the profile form. `photo_path` is not mass-assignable. The photo URL is built from `APP_URL`, so it must match the address the app is served on. Tests: `tests/Feature/ProfileTest.php`.
- Middleware: `app/Http/Middleware/EnsureUserIsActive.php`, appended to the `web` group in `bootstrap/app.php:16`.
- Gates: `app/Providers/AppServiceProvider.php:24-29`.
- Views: `resources/views/auth/*` (login, forgot-password, reset-password, verify-email, confirm-password), `resources/views/profile/*`, `resources/views/dashboard.blade.php`, the layouts and components (see D).
- Other:
  - `database/factories/UserFactory.php` — fake name and unique email, verified, password `password` hashed once and reused, `role` employee, `is_active` true; states `unverified()`, `admin()`, `employee()`, `inactive()`.
  - `database/seeders/AdminSeeder.php` — creates the first Admin from `config('auth.seed_admin')`; called by `database/seeders/DatabaseSeeder.php` (no test user is seeded any more). Outside production `DatabaseSeeder` then runs the demo seeders, in order: `UserSeeder` (3 demo Employees, one deactivated), `PlanSeeder` (7 plans, two of them hourly, one inactive), `SubscriberSeeder` (30, two deactivated), `SubscriptionSeeder` (every status, a renewal chain, an open renewal, a day pass, hourly ones active now, expired, scheduled and awaiting payment), `PaymentSeeder` (full, two-part, partial and one voided payment; one expired period keeps a balance), `SubscriptionFreezeSeeder` (running, ended and planned freezes). Dates are relative to today, each seeder refuses to run in production and skips a table that already has data, and the data already matches what the nightly command would produce. Tested by `tests/Feature/Database/DemoSeederTest.php`.
  - `config/auth.php` — `web` guard, `users` provider, `users` password broker, and the `seed_admin` key (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`).

**4. Database**
- `users`: `id`, `name`, `email` (unique), `email_verified_at` (nullable), `password`, `remember_token`, `timestamps`, `role` (enum `admin`/`employee`, default `employee`), `is_active` (boolean, default `true`). The last two come from `2026_12_08_000000_add_role_and_is_active_to_users_table.php`. `deleted_at` and `deleted_by` (nullable FK to `users`, restrict) come from `2026_12_09_000009_add_soft_deletes_to_core_tables.php`; the unique index on `email` covers deleted users too.
- `password_reset_tokens`: `email` (primary key), `token`, `created_at`. Used by the Breeze password reset.
- `sessions.user_id` refers to users logically, but it is **not** a foreign key constraint (`foreignId()->nullable()->index()` without `constrained()`).
- Relationships: none defined on `User`.

**5. Technical Stack** — Laravel Breeze (Blade), Laravel Auth (`web` session guard), Gates, Eloquent, PHP enum cast, Faker for factories.

**6. Workflow**
- Login: `POST /login` → `LoginRequest::authenticate()` (rate-limited, `is_active => true`) → session regenerated → redirect to `dashboard`.
- Every web request: `web` group → `EnsureUserIsActive` → if the user is inactive: logout, invalidate the session, regenerate the CSRF token, redirect to `login` with "Your account is inactive.". No extra queries (it uses the already-resolved user).
- First Admin: `php artisan db:seed` → `AdminSeeder` → throws a `RuntimeException` for missing keys, an invalid email or a weak password; lowercases the email; does nothing (warning) if the email already exists.

**7. Dependencies** — Database, sessions (C.5). Password reset and verification emails use the mail config (`log` mailer in `.env.example`). The Gates are used by Staff Management (C.7, `manage-staff`), Subscribers (C.8, `toggle-subscriber`) and Plans (C.9, `manage-plans`); Subscriptions (C.11, `cancel-subscription`), Payments (C.12, `void-payment`) and the Dashboard (C.13, `view-payment-totals`, checked in the controller and the Form Request, no route middleware).

**8. Tests**
- `tests/Feature/Auth/AuthenticationTest.php` (incl. inactive login fails generically, admin logs in, guests redirected from `/dashboard`, `/profile`, `/staff`, `/staff/create`), `RegistrationTest.php` (`GET`/`POST /register` → 404), `EnsureUserIsActiveTest.php`, `GatesTest.php`, and the Breeze-generated `EmailVerificationTest.php`, `PasswordConfirmationTest.php`, `PasswordResetTest.php`, `PasswordUpdateTest.php`.
- `tests/Feature/ProfileTest.php` (`DELETE /profile` → 405; `PATCH` ignores `role`/`is_active`).
- `tests/Feature/Database/AdminSeederTest.php`, `tests/Feature/Database/UserRoleColumnsTest.php`.

---

### C.5 Database-Backed Sessions, Cache and Queue

**1. Description** — `.env.example` sets `SESSION_DRIVER=database`, `CACHE_STORE=database` and `QUEUE_CONNECTION=database`, and the migrations create the tables these drivers need. **No Job classes, cached values or scheduled tasks exist in app code.** The infrastructure is ready but unused, apart from sessions on web requests.

**2. Routes** — None.

**3. Related Files** — `config/session.php`, `config/cache.php`, `config/queue.php`, `database/migrations/0001_01_01_000000_create_users_table.php` (`sessions`), `0001_01_01_000001_create_cache_table.php`, `0001_01_01_000002_create_jobs_table.php`.

**4. Database**
- `sessions`: `id` (primary key), `user_id` (nullable, indexed), `ip_address`, `user_agent`, `payload`, `last_activity` (indexed).
- `cache`: `key` (primary key), `value`, `expiration` (indexed). `cache_locks`: `key` (primary key), `owner`, `expiration` (indexed).
- `jobs`: `id`, `queue` (indexed), `payload`, `attempts`, `reserved_at`, `available_at`, `created_at`.
- `job_batches`: `id` (primary key), `name`, job counters, `failed_job_ids`, `options`, `cancelled_at`, `created_at`, `finished_at`.
- `failed_jobs`: `id`, `uuid` (unique), `connection`, `queue`, `payload`, `exception`, `failed_at`; composite index on (`connection`, `queue`, `failed_at`).
- No models; the framework accesses these tables directly.

**5. Technical Stack** — Laravel Session, Cache and Queue (database drivers). `composer dev` / `php artisan dev` starts `queue:listen --tries=1 --timeout=0` alongside the server.

**6. Workflow** — Sessions: every `web` request reads and writes the `sessions` table. Queue and cache: no producers exist yet.

**7. Dependencies** — Migrations must run before any web request when the database drivers are active.

**8. Tests** — None. Tests override these with `array` / `sync` drivers in `phpunit.xml`.

---

### C.6 `inspire` Console Command

**1. Description** — `php artisan inspire` prints a random quote from `Illuminate\Foundation\Inspiring`. Stock example command.

**2. Routes** — None (console). **3. Files** — `routes/console.php`. **4. Database** — None. **5. Stack** — Artisan closure commands. **6. Workflow** — CLI → `Artisan::command('inspire')` → `$this->comment(...)`. **7. Dependencies** — None. **8. Tests** — None.

---

### C.7 Staff Management

**1. Description** — The Admin manages staff accounts: a paginated list of all users, creating an Employee, and deactivating an Employee. New accounts are always active Employees; the role never comes from input. Only Employees can be deactivated, and never yourself. The Admin also **deletes** an Employee (same rule: an Employee who isn't yourself; `DeleteStaffRequest` extends `DeactivateStaffRequest`): a soft delete that keeps who deleted them (`deleted_by`), after which they can't sign in (C.4) and their name stays on the records they made. "Deleted staff" (`staff.index?status=deleted`) lists them with the deletion day and a Restore button; restoring clears `deleted_by`. A new employee can't take a deleted one's email ("A deleted staff member already has this email. Restore them instead."). Editing staff, reactivation and adding or promoting an Admin are **not implemented**.

**2. Routes** — `routes/web.php:22-25`:

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `staff` | `staff.index` | `StaffController@index` | `web`, `auth`, `can:manage-staff` |
| GET, HEAD | `staff/create` | `staff.create` | `StaffController@create` | `web`, `auth`, `can:manage-staff` |
| POST | `staff` | `staff.store` | `StaffController@store` | `web`, `auth`, `can:manage-staff` |
| PATCH | `staff/{user}/deactivate` | `staff.deactivate` | `StaffController@deactivate` | `web`, `auth`, `can:manage-staff` |
| PATCH | `staff/{user}/activate` | `staff.activate` | `StaffController@activate` (`ActivateStaffRequest`: same rules as deactivate — an Employee, never yourself; "Employee Activated Successfully") | `web`, `auth`, `can:manage-staff` |
| DELETE | `staff/{user}` | `staff.destroy` | `StaffController@destroy` | `web`, `auth`, `can:manage-staff` |
| PATCH | `staff/{user}/restore` | `staff.restore` | `StaffController@restore` (route `withTrashed()`; a user who isn't deleted → 404) | `web`, `auth`, `can:manage-staff` |

**3. Related Files**
- Controller: `app/Http/Controllers/StaffController.php` (thin).
- Service: `app/Services/StaffService.php` — `paginate()` (30 per page, `latest('id')`, selects `id`, `name`, `email`, `role`, `is_active`), `create()` (sets `role` = Employee and `is_active` = true explicitly), `deactivate()`, `paginate(bool $deleted)` (only deleted users, with `deleted_at`, when true), `delete(User, int $userId)` (sets `deleted_by` and soft deletes in one transaction), `restore()`.
- Requests: `app/Http/Requests/Staff/StoreStaffRequest.php` (re-checks `manage-staff`; `name`, `email` lowercase and unique, `password` confirmed with `Password::defaults()`), `app/Http/Requests/Staff/DeactivateStaffRequest.php` (`manage-staff`, target is an Employee, target isn't yourself; otherwise 403), `DeleteStaffRequest.php` (the same rule), `RestoreStaffRequest.php` (`manage-staff`), `IndexStaffRequest.php` (`manage-staff`; `status` nullable `in:deleted`).
- Views: `resources/views/staff/index.blade.php` (table, empty state, Deactivate and Delete buttons with confirm dialogs, a "Deleted staff" / "Current staff" link, Restore in the deleted view), `resources/views/staff/create.blade.php`. The "Staff" menu link in `resources/views/layouts/navigation.blade.php` is behind `@can('manage-staff')`.

**4. Database** — `users` (see C.4). No new tables. Single writes, no transaction.

**5. Technical Stack** — Blade with Breeze components, Form Requests, a service, a Gate.

**6. Workflow** — `POST /staff` → `web` + `EnsureUserIsActive` → `auth` → `can:manage-staff` → `StoreStaffRequest` → `StaffController@store` → `StaffService::create()` → redirect to `staff.index` with "Employee Created Successfully". `PATCH /staff/{user}/deactivate` follows the same path with `DeactivateStaffRequest` → `StaffService::deactivate()` → "Employee Deactivated Successfully"; the deactivated user is logged out on their next request (C.4). `DELETE /staff/{user}` → `DeleteStaffRequest` → `StaffService::delete()` → "Employee Deleted Successfully"; `PATCH /staff/{user}/restore` → `RestoreStaffRequest` → `StaffService::restore()` → "Employee Restored Successfully" (both redirect to `staff.index`).

**7. Dependencies** — User Accounts (C.4): the `User` model, the `manage-staff` Gate, `EnsureUserIsActive`, the Breeze layout.

**8. Tests** — `tests/Feature/Staff/StaffManagementTest.php`.

---

### C.8 Subscribers

**1. Description** — Any signed-in staff member (Admin or Employee) lists, searches, adds, views and edits subscribers. The list is paginated (30 per page, newest first) and searchable by name (case-insensitive) or phone, with an Active / Inactive filter. Phones are normalized before validation (spaces, `-`, `.`, `(`, `)` removed) and must be unique; email is optional and unique, and is trimmed and lowercased before validation (so `Ali@Gmail.com` is saved as `ali@gmail.com`). New subscribers are always active; `is_active` never comes from input. Only the Admin can activate or deactivate (`toggle-subscriber`). **Delete and restore (2026-12-09, D-38…D-41):** the Admin (`toggle-subscriber`) deletes a subscriber from their page. Refused (shown in place of the Delete button, and again under a row lock): "This subscriber has a current subscription (awaiting payment, scheduled, active or frozen), so they can't be deleted." (any unit), or "The subscriber still owes :amount, so they can't be deleted. Record the remaining payments first.". `SubscriberService::delete()` locks the subscriber row and, in one transaction, soft deletes the subscriber's freezes, payments and subscriptions, then the subscriber (with `deleted_by`). Their records then leave every list, tab, balance, count and total, and the nightly command, and their URLs (pay, collect, cancel, freeze, unfreeze, renew, void, add subscription) return 404. "Deleted" in the status filter (Admin only; `?status=deleted` → 403 for an Employee) lists them with the deletion day and a Restore button; `restore()` brings back the subscriber and all their soft-deleted records and clears `deleted_by`. Nothing else ever soft deletes those child rows. A new or edited subscriber can't take a deleted one's phone or email ("A deleted subscriber already has this phone. Restore them instead." / "…this email…"). The subscriber page lists its current and past subscriptions (C.11) and an empty "Payments" section; payments are **not implemented** yet.

**2. Routes** — `routes/web.php:27-34`:

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `subscribers` | `subscribers.index` | `SubscriberController@index` | `web`, `auth` |
| GET, HEAD | `subscribers/create` | `subscribers.create` | `SubscriberController@create` | `web`, `auth` |
| POST | `subscribers` | `subscribers.store` | `SubscriberController@store` | `web`, `auth` |
| GET, HEAD | `subscribers/{subscriber}` | `subscribers.show` | `SubscriberController@show` | `web`, `auth` |
| GET, HEAD | `subscribers/{subscriber}/edit` | `subscribers.edit` | `SubscriberController@edit` | `web`, `auth` |
| PUT, PATCH | `subscribers/{subscriber}` | `subscribers.update` | `SubscriberController@update` | `web`, `auth` |
| PATCH | `subscribers/{subscriber}/activate` | `subscribers.activate` | `SubscriberController@activate` | `web`, `auth`, `can:toggle-subscriber` |
| PATCH | `subscribers/{subscriber}/deactivate` | `subscribers.deactivate` | `SubscriberController@deactivate` | `web`, `auth`, `can:toggle-subscriber` |
| DELETE | `subscribers/{subscriber}` | `subscribers.destroy` | `SubscriberController@destroy` ("Subscriber Deleted Successfully" → `subscribers.index`) | `web`, `auth`, `can:toggle-subscriber` |
| PATCH | `subscribers/{subscriber}/restore` | `subscribers.restore` | `SubscriberController@restore` (route `withTrashed()`; not deleted → 404; "Subscriber Restored Successfully" → `subscribers.show`) | `web`, `auth`, `can:toggle-subscriber` |

**3. Related Files**
- Controller: `app/Http/Controllers/SubscriberController.php` (thin; `show` / `edit` use the route-bound model).
- Service: `app/Services/SubscriberService.php` — `paginate($filters)` (selects `id`, `full_name`, `phone`, `email`, `is_active`; name search with `lower(full_name) like ? escape '!'` and escaped wildcards; phone search only when the normalized term is digits with an optional leading `+`; `withQueryString()`), `create()` (sets `is_active` = true), `update()`, `activate()`, `deactivate()`, `deleteRefusal(Subscriber $loaded, string $owed)` (on loaded data; the show page passes the total it already computed), `delete(Subscriber, int $userId)`, `restore()`.
- Model: `app/Models/Subscriber.php` (`SoftDeletes`; `$fillable` without `is_active`; `is_active` boolean cast; `normalizePhone()`). Factory: `database/factories/SubscriberFactory.php` (`inactive()` state).
- Requests: `app/Http/Requests/Subscriber/IndexSubscriberRequest.php` (`search` max 100, `status` in `active`/`inactive`/`deleted`, `deleted` only for `toggle-subscriber`; invalid filters redirect to `subscribers.index`), `StoreSubscriberRequest.php` / `UpdateSubscriberRequest.php` (phone normalized in `prepareForValidation()`, `regex:/^\+?[0-9]{7,15}$/`, unique phone and email among subscribers that aren't deleted (`withoutTrashed()`) plus a closure naming a deleted owner; Update uses `sometimes` and `ignore()` the current subscriber), `ToggleSubscriberRequest.php` (re-checks `toggle-subscriber`; also used by destroy and restore).
- Views: `resources/views/subscribers/{index,create,edit,show}.blade.php`. The "Subscribers" menu link in `resources/views/layouts/navigation.blade.php` is shown to all staff.

**4. Database** — `subscribers` (see E). Single writes, no transaction.

**5. Technical Stack** — Blade with Breeze components, Form Requests, a service, a Gate.

**6. Workflow** — `POST /subscribers` → `web` + `EnsureUserIsActive` → `auth` → `StoreSubscriberRequest` (normalize phone, validate) → `SubscriberController@store` → `SubscriberService::create()` → redirect to `subscribers.index` with "Subscriber Created Successfully". `PUT /subscribers/{subscriber}` follows the same path with `UpdateSubscriberRequest` → "Subscriber Updated Successfully". `PATCH /subscribers/{subscriber}/deactivate` (or `activate`) → `can:toggle-subscriber` → `ToggleSubscriberRequest` → `SubscriberService::deactivate()` → redirect to `subscribers.show` with "Subscriber Deactivated Successfully" / "Subscriber Activated Successfully".

**7. Dependencies** — User Accounts (C.4): `auth`, `EnsureUserIsActive`, the `toggle-subscriber` Gate, the Breeze layout.

**8. Tests** — `tests/Feature/Subscriber/SubscriberManagementTest.php`, `tests/Feature/Subscriber/SubscriberSearchTest.php`, `tests/Feature/Database/SubscribersTableTest.php`, `tests/Unit/Subscriber/SubscriberPhoneNormalizationTest.php`.

---

### C.9 Plans

**1. Description** — Any signed-in staff member (Admin or Employee) lists and views membership plans. The list is paginated (30 per page, ordered by name, then id) with an Active / Inactive filter. Only the Admin (`manage-plans`) adds, edits, activates and deactivates plans; the "Add plan" and "Edit" controls are hidden from Employees. A plan has a `name` that is unique regardless of case ("Gold" and "gold" are the same name; enforced by `Plan::nameTaken()` and the `plans_name_lower_unique` index on `lower(name)`), a `price` (0 to 99,999,999.99, at most 2 decimals, shown with the currency `config('app.currency')` = `ILS`), a duration unit `duration_unit` (`PlanDurationUnit`: `days` or `hours`, D-33, chosen with radio buttons; the form shows only the fields of the chosen unit; once the plan has any subscription the unit is fixed — D-37, `Plan::hasSubscriptions()`, `UpdatePlanRequest` refuses a change and the edit page disables the radios), a `duration_days` (1 to 3650), a `max_freeze_days` (0 = no freezing, never more than the duration), for hourly plans a `duration_hours` (whole hours 1 to 12) and optional free-text `features` (one per line, max 2000 characters, always escaped; the plan page lists one feature per line and the list previews the first three). All fields are required on update too, so `max_freeze_days ≤ duration_days` always holds. A request without `duration_unit` keeps `days` (Store) or the plan's current unit (Update). `PlanService` enforces the invariants: an hourly plan always has `duration_days = 1` and `max_freeze_days = 0` (it ends by midnight and can't be frozen); a day-based plan has `duration_hours = null`. The unit may change on edit; subscriptions keep their snapshots. New plans are always active; `is_active` never comes from input. **Delete and restore (2026-12-09, D-38…D-41):** the Admin (`manage-plans`) deletes a plan from its page (soft delete with `deleted_by`, no refusal): it can't be chosen for new subscriptions (`StoreSubscriptionRequest` `exists` rule `withoutTrashed()`, `Plan::active()` skips it) or renewed (D-25 message), while existing subscriptions keep their snapshots and still show its name (`Subscription::plan()` uses `withTrashed()`). "Deleted" in the status filter (Admin only; `?status=deleted` → 403 for an Employee) lists deleted plans with the deletion day and a Restore button (no show/edit links). `Plan::nameTaken()` includes deleted plans (the `lower(name)` index covers them); a name taken by a deleted plan gets "A deleted plan already has this name. Restore it instead." (`Plan::nameTakenByDeleted()`). `Plan::hasSubscriptions()` counts a deleted subscriber's subscriptions too. Subscriptions (C.11) use only active plans and copy the plan's price, duration and freeze allowance when created, so later plan edits don't change them.

**2. Routes** — `routes/web.php:36-45`. The write group is registered **before** the read group; otherwise `plans/{plan}` (show) would match `plans/create`.

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `plans` | `plans.index` | `PlanController@index` | `web`, `auth` |
| GET, HEAD | `plans/create` | `plans.create` | `PlanController@create` | `web`, `auth`, `can:manage-plans` |
| POST | `plans` | `plans.store` | `PlanController@store` | `web`, `auth`, `can:manage-plans` |
| GET, HEAD | `plans/{plan}` | `plans.show` | `PlanController@show` | `web`, `auth` |
| GET, HEAD | `plans/{plan}/edit` | `plans.edit` | `PlanController@edit` | `web`, `auth`, `can:manage-plans` |
| PUT, PATCH | `plans/{plan}` | `plans.update` | `PlanController@update` | `web`, `auth`, `can:manage-plans` |
| PATCH | `plans/{plan}/activate` | `plans.activate` | `PlanController@activate` | `web`, `auth`, `can:manage-plans` |
| PATCH | `plans/{plan}/deactivate` | `plans.deactivate` | `PlanController@deactivate` | `web`, `auth`, `can:manage-plans` |
| DELETE | `plans/{plan}` | `plans.destroy` | `PlanController@destroy` ("Plan Deleted Successfully" → `plans.index`) | `web`, `auth`, `can:manage-plans` |
| PATCH | `plans/{plan}/restore` | `plans.restore` | `PlanController@restore` (route `withTrashed()`; not deleted → 404; "Plan Restored Successfully" → `plans.show`) | `web`, `auth`, `can:manage-plans` |

**3. Related Files**
- Controller: `app/Http/Controllers/PlanController.php` (thin; `show` / `edit` use the route-bound model).
- Service: `app/Services/PlanService.php` — `paginate($filters)` (selects `id`, `name`, `price`, `duration_unit`, `duration_days`, `duration_hours`, `max_freeze_days`, `features`, `is_active`; status filter; `orderBy('name')->orderBy('id')`; `withQueryString()`), `create()` (sets `is_active` = true), `update()` (both through the private `withDurationRules()`), `activate()`, `deactivate()`, `activeOptions(bool $hourlyOnly = false)`, `delete(Plan, int $userId)`, `restore()`; `paginate()` with `status=deleted` lists only deleted plans (with `deleted_at`).
- Model: `app/Models/Plan.php` (`$fillable` without `is_active`; casts `price` `decimal:2` (a string such as `"25.50"`), `duration_unit` `PlanDurationUnit`, `duration_days` / `duration_hours` / `max_freeze_days` integer, `is_active` boolean; `isHourly()`, `durationLabel()` ("3 hours" / "30 days"); no relationships). Enum: `app/Enums/PlanDurationUnit.php` (`label()`). Factory: `database/factories/PlanFactory.php` (unique name, price as a 2-decimal string, unit days, duration 30/90/180/365, freeze 0–14, `inactive()` and `hourly(int $hours = 2)` states).
- Requests: `app/Http/Requests/Plan/IndexPlanRequest.php` (`status` in `active`/`inactive`/`deleted`, `deleted` only for `manage-plans`; invalid filters redirect to `plans.index`), `StorePlanRequest.php` / `UpdatePlanRequest.php` (re-check `manage-plans`; `name` unique regardless of case through a closure calling `Plan::nameTaken()` (Update ignores the current plan), `price` `numeric|decimal:0,2|min:0|max:99999999.99`, `duration_unit` `Rule::enum(PlanDurationUnit)` (defaulted in `prepareForValidation()`), `duration_days` `integer|min:1|max:3650` and `max_freeze_days` `integer|min:0|lte:duration_days` (both `exclude_unless:duration_unit,days`), `duration_hours` `integer|min:1|max:12` (`exclude_unless:duration_unit,hours`), `features` nullable max 2000), `TogglePlanRequest.php` (re-checks `manage-plans`; also used by destroy and restore).
- Views: `resources/views/plans/{index,create,edit,show}.blade.php`, `plans/partials/fields.blade.php` and `plans/partials/freeze-bar.blade.php` (decorative bar: freeze allowance as a share of the duration). The "Plans" menu link in `resources/views/layouts/navigation.blade.php` is shown to all staff.

**4. Database** — `plans` (see E). Single writes, no transaction.

**5. Technical Stack** — Blade with the `ui-*` visual system, Form Requests, a service, a Gate.

**6. Workflow** — `POST /plans` → `web` + `EnsureUserIsActive` → `auth` → `can:manage-plans` → `StorePlanRequest` → `PlanController@store` → `PlanService::create()` → redirect to `plans.index` with "Plan Created Successfully". `PUT /plans/{plan}` follows the same path with `UpdatePlanRequest` → "Plan Updated Successfully" (redirect to `plans.index`). `PATCH /plans/{plan}/deactivate` (or `activate`) → `can:manage-plans` → `TogglePlanRequest` → `PlanService::deactivate()` → redirect to `plans.show` with "Plan Deactivated Successfully" / "Plan Activated Successfully".

**7. Dependencies** — User Accounts (C.4): `auth`, `EnsureUserIsActive`, the `manage-plans` Gate, the Breeze layout. No other module depends on Plans yet.

**8. Tests** — `tests/Feature/Plan/PlanManagementTest.php`, `tests/Feature/Plan/PlanListTest.php`, `tests/Feature/Database/PlansTableTest.php`.

---

### C.10 Interface Language (Arabic / English)

**1. Description** — Every page and message is available in Arabic and English. Arabic is the default (`config('app.locale')` = `ar` unless `APP_LOCALE` says otherwise) and is laid out right-to-left (`<html dir="rtl">` in both layouts). Anyone, guest or staff, can switch with the button in the top bar or on the sign-in pages; the choice is kept in a `locale` cookie for 5 years, so it survives sign-out. No database change.

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| POST | `locale` | `locale.update` | `LocaleController` (invokable) | `web` |

**3. Related Files**
- Config: `config/app.php` — `locales` (`['ar', 'en']`), `locale` default `ar`; `.env.example` `APP_LOCALE=ar`.
- Middleware: `app/Http/Middleware/SetLocale.php`, appended to the `web` group **before** `EnsureUserIsActive` (`bootstrap/app.php`), so its message is translated. An unsupported cookie value is ignored.
- Request / controller: `app/Http/Requests/Locale/UpdateLocaleRequest.php` (`locale` in `app.locales`), `app/Http/Controllers/LocaleController.php` (forever cookie, redirect back).
- Translations: `lang/ar.json` (all view text, roles, flash messages, pagination words; Arabic plurals have 6 forms), `lang/ar/{auth,passwords,pagination,validation}.php` (validation field names under `attributes`). English uses the keys themselves and Laravel's built-in files.
- Views: `resources/views/components/locale-switch.blade.php`; `layouts/app.blade.php` translates `session('success')` where it is shown (controllers keep the English key); phone numbers, prices and email inputs are kept left-to-right with `dir="ltr"`.
- Styles: `IBM Plex Sans Arabic` (Bunny, `arabic` subset, not preloaded) after Instrument Sans in `--font-sans`; `:lang(ar)` turns letter-spacing off (`resources/css/app.css`).

**4. Database** — None.

**5. Dependencies** — Used by every page. Tests run in English (`phpunit.xml` `APP_LOCALE=en`).

**6. Tests** — `tests/Feature/LocaleTest.php`.

---

### C.11 Subscriptions

**1. Description** — A subscription links a subscriber to a plan for a period. Any signed-in staff member adds one from the subscriber page: pick an **active** plan and a start date (today or later, `Asia/Jerusalem`). The server copies the plan's price, duration and freeze allowance (`*_snapshot` columns), computes `ends_on = starts_on + duration − 1`, and sets the status to `pending_payment`; there is no price or status field in the form. A subscriber can't get a new subscription while one is **current** (`pending_payment`, `scheduled`, `active` or `frozen`; D-06), or while the subscriber is inactive; the check runs again under a row lock (`lockForUpdate` on the subscriber, inside a transaction) so two simultaneous requests can't both pass on PostgreSQL. Staff see six tabs on `subscriptions.index` (`?view=`): `near_expiry` (default; active subscriptions ending from today to today + 7, D-15), `pending_payment` (by `starts_on`, `id`), `active` and `frozen` (by `ends_on`, `id`; added with the Dashboard, D-30), `expired`, and `balance` (C.12). Only the Admin cancels (`cancel-subscription`), from `pending_payment`, `scheduled`, `active` or `frozen`; cancelled is final. Statuses change only through `SubscriptionService` transitions (a conditional `UPDATE … WHERE status IN (…)`; anything else is refused). `markFullyPaid()` (pending → active, or scheduled when the start is in the future) is called by Payments (C.12) and for free plans. Subscriptions use `SoftDeletes`: they are soft deleted only together with their subscriber (C.8), which hides them from every tab, count and the nightly command until the subscriber is restored.

**Hourly subscriptions (D-33…D-36, added 2026-12-09)** — On an hourly plan staff also pick a start time (`start_time`, `H:i`, required for an hourly plan; the field shows only for hourly plans). `starts_at` = start date + time, `ends_at` = `starts_at` + the plan's hours; `starts_on` = `ends_on` = the start day; the snapshots `duration_unit_snapshot` / `duration_hours_snapshot` keep the terms. Refused (on `start_time`): no start time ("Choose a start time for an hourly plan."), a period already over ("This period would already be over. Choose a later start time." — a start earlier today is fine while the end is still ahead), an end after midnight of the start day ("An hourly subscription must end by midnight of its start day."; ending exactly at 24:00 is allowed and shown as `24:00`), a start time that doesn't exist because of the spring clock change ("That start time doesn't exist on this day because of the clock change. Choose another time.", GOTCHA-006), or an overlap with another hourly subscription of the subscriber that isn't cancelled (half-open intervals, expired ones count: "This subscriber already has an hourly subscription at this time."; checked under the subscriber lock). Hourly subscriptions don't count for D-06: a subscriber may hold a day-based subscription plus hourly ones, and neither blocks the other; when a current day-based subscription exists the create page lists only hourly plans with the note "This subscriber already has a current subscription, so only hourly plans can be added now." (`SubscriptionService::blocksDayPlans()`; `createRefusal()` shows the D-06 refusal only when no active hourly plan exists). D-27 (money owed) applies to all. Payment works as for days: fully paid (or free) → `scheduled` before `starts_at`, `active` from `starts_at`, `expired` at once when paid after `ends_at` (the payment stays recorded); no D-29 shift. Hourly subscriptions can't be frozen or renewed (D-36: "Hourly subscriptions can't be frozen or renewed. For more time, add a new hourly subscription."; the controls are hidden and `FreezeService::options()` / `RenewalService::options()` leave hourly subscriptions out; `FreezeService::refusal()` / `RenewalService::refusal()` check it first); they never take the renewal slot of the day-based chain, and a day-based period whose plan was switched to hours since is refused renewal with the same message. The lists show the date plus the time range (`Subscription::timeRange()`, e.g. `2026-12-09 10:00–12:00`). The near-expiry tab is day-based only. `SubscriptionService::paginate()` and `SubscriberService::find()` select the extra columns (`duration_unit_snapshot`, `duration_hours_snapshot`, `starts_at`, `ends_at`); without them `isHourly()` would silently be false.

**Freeze (D-03, D-04, D-26, added 2026-12-09)** — Any staff member freezes an **active** subscription from the "Freeze and renewal" section of the subscriber page: from (today or later) and to (not after `ends_on`) dates, both days counted, and an optional reason (max 500). Refused when the plan snapshot allows 0 freeze days, when the days would exceed `max_freeze_days_snapshot` minus the days of every freeze that isn't cancelled, when it overlaps a planned or running freeze, when the subscription has an open renewal, or when the subscriber is deactivated (D-28). A freeze starting today runs at once (subscription → `frozen`); a later one is `planned` and the daily command starts it. Ending a freeze adds its days to `ends_on` and sets the subscription back to `active`: at the planned end (the command, the day after the last day) or early ("Unfreeze" on day X counts X − start days; on the start day 0). "Cancel freeze" on a planned freeze sets it `cancelled` with 0 days and changes nothing else. Cancelling a subscription (Admin) closes its open freezes in the same transaction: a planned one is cancelled (0 days), a running one ends with the days before the cancellation day; `ends_on` doesn't move. `FreezeService` locks the subscription row; the freeze rows record who froze and who unfroze, and when.

**Renewal (D-07, D-25, D-26, BR-06, added 2026-12-09)** — Any staff member renews an **active** subscription with 0–7 days left, or the newest **expired** one that wasn't renewed. The new subscription copies the plan's **current** terms, sets `previous_subscription_id`, starts the day after the current `ends_on` (or today when expired, or when that day has passed) and is `pending_payment` (a free plan is paid at once). Refused while the subscription is frozen or has a planned freeze, when it already has an open renewal or was already renewed, when an older period is posted while a newer one exists, when the subscriber has another current subscription or is inactive, when the plan is now inactive or deleted (D-25, same message), or while the subscriber still owes money on any subscription that isn't cancelled (BR-06, the amount is shown). `RenewalService` locks the subscriber row, then the subscription row. The subscriptions table shows "Renewal of the period ending …" under a renewal's plan name. An active period whose `ends_on` has passed (before the nightly run) is expired in the same transaction, so two periods are never active together. A renewal fully paid after its planned start starts on the payment day and its `ends_on` moves by the same days (D-29, in `SubscriptionService::markFullyPaid()`). A plain new subscription is still refused while a renewal is current (D-06), and while the subscriber owes money on any non-cancelled subscription (D-27, `SubscriptionService::createRefusal()`; the subscriber page shows the reason instead of the "Add subscription" button).

**2. Routes** — `routes/web.php`. The subscriber id comes from the URL, never from input.

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `subscriptions` | `subscriptions.index` | `SubscriptionController@index` | `web`, `auth` |
| GET, HEAD | `subscribers/{subscriber}/subscriptions/create` | `subscribers.subscriptions.create` | `SubscriptionController@create` | `web`, `auth` |
| POST | `subscribers/{subscriber}/subscriptions` | `subscribers.subscriptions.store` | `SubscriptionController@store` | `web`, `auth` |
| PATCH | `subscriptions/{subscription}/cancel` | `subscriptions.cancel` | `SubscriptionController@cancel` | `web`, `auth`, `can:cancel-subscription` |
| POST | `subscriptions/{subscription}/freezes` | `subscriptions.freezes.store` | `SubscriptionFreezeController@store` | `web`, `auth` |
| PATCH | `freezes/{freeze}/unfreeze` | `freezes.unfreeze` | `SubscriptionFreezeController@unfreeze` (unfreeze a running freeze, or cancel a planned one) | `web`, `auth` |
| POST | `subscriptions/{subscription}/renew` | `subscriptions.renew` | `SubscriptionController@renew` | `web`, `auth` |

Scheduled command: `subscriptions:update-statuses`, every five minutes (`routes/console.php`, `everyFiveMinutes()->withoutOverlapping(10)`, so hourly periods start and end on time; the lock expires after 10 minutes; production needs the scheduler cron), in this order: `scheduled` → `active` when `starts_on ≤ today` (day-based) or `starts_at ≤ now` (hourly); then due freezes (`SubscriptionService::applyDueFreezes()`, one transaction and row lock per subscription, oldest first, so missed days are caught up): planned freezes with `starts_on ≤ today` start (`active` → `frozen`) and running freezes with `ends_on < today` end (`frozen` → `active`, `ends_on` + the freeze days); then `active` → `expired` when `ends_on < today` (day-based) or `ends_at ≤ now` (hourly), so expiry sees the moved end dates. Output: `Activated {a}, expired {e}.` and `Started {s} freezes, ended {n} freezes.` Running it twice changes nothing more.

**3. Related Files**
- Enum: `app/Enums/SubscriptionStatus.php` (`label()`, `isCancellable()`, `isCurrent()`, `blocking()`).
- Model: `app/Models/Subscription.php` (nothing mass-assignable; casts dates, `price_snapshot` `decimal:2`, status enum; `subscriber()`, `plan()`). `Subscriber::subscriptions()`, `Plan::scopeActive()`. Factory: `database/factories/SubscriptionFactory.php` (one state per status).
- Service: `app/Services/SubscriptionService.php` — `paginate()` (30 per page, one branch per tab; the near-expiry filter is the private `whereNearExpiry()`), `countNearExpiry()` and `totalOwed()` (used by the Dashboard, C.13; `totalOwed()` must stay in step with the `balance` branch), `create()`, `canCreateFor()`, `markFullyPaid()`, `cancel()`, `activateDue()`, `expireEnded()`, `updateStatuses()`. `PlanService::activeOptions()` feeds the plan select; `SubscriberService::find()` eager-loads the subscriber's subscriptions with their plan.
- Requests: `app/Http/Requests/Subscription/StoreSubscriptionRequest.php` (`plan_id` exists and active, `starts_on` `Y-m-d` today or later, `start_time` `H:i` required when the plan is hourly), `IndexSubscriptionRequest.php` (`view` = `near_expiry` / `pending_payment` / `active` / `frozen` / `expired` / `balance`; anything else redirects to `subscriptions.index`), `CancelSubscriptionRequest.php` (re-checks `cancel-subscription`).
- Command: `app/Console/Commands/UpdateSubscriptionStatuses.php`.
- Freeze and renewal: `app/Enums/FreezeStatus.php` (planned, running, ended, cancelled), `app/Models/SubscriptionFreeze.php` (`plannedDays()`, `subscription()`, `performer()`, `unfrozenBy()`), `Subscription::freezes()` / `freezeDaysUsed()` / `freezeDaysLeft()`, `app/Services/FreezeService.php` (`refusal()`, `options()`, `freeze()`, `unfreeze()`), `app/Services/RenewalService.php` (`refusal()`, `options()`, `renew()`), `SubscriptionService::startPeriod()` (shared by `create()` and renewal), `freeze()`, `endFreeze()`, `applyDueFreezes()`, `app/Http/Controllers/SubscriptionFreezeController.php`, `SubscriptionController@renew`, `app/Http/Requests/SubscriptionFreeze/StoreSubscriptionFreezeRequest.php` (error bag `freeze-{subscription id}`; unfreeze and renew use `unfreeze-{freeze id}` and `renew-{subscription id}`), view `resources/views/subscribers/partials/freezes.blade.php`. `SubscriberService::find()` eager-loads the freezes with who froze and unfroze. Factory: `SubscriptionFreezeFactory` (`running()`, `ended()`, `cancelled()`).
- Views: `resources/views/subscriptions/{index,create}.blade.php`; the subscriptions section of `resources/views/subscribers/show.blade.php`; the "Subscriptions" menu link.

**4. Database** — `subscriptions`, `subscription_freezes` (see E). Create and renewal run in a transaction with the subscriber row locked; freeze and unfreeze lock the subscription row.

**5. Dependencies** — Subscribers (C.8), Plans (C.9), User Accounts (C.4, `created_by`, the Gate), Interface Language (C.10). The scheduler must run (`php artisan schedule:run` every minute via cron, or `schedule:work`) for statuses to change on their own.

**6. Tests** — `tests/Feature/Subscription/*`, `tests/Unit/Subscription/*`.

---

### C.12 Payments

**1. Description** — Manual payments only (D-01: no gateway, invoices or refunds). Any staff member records a payment on the subscriber page for a subscription that is not cancelled and still owes money (D-21): amount (0 < amount ≤ remaining, 2 decimals; partial payments allowed, D-02), date (not in the future and not before the day the subscription was added, D-24), method (cash, bank transfer, card) and an optional reference. Each form carries a one-time `form_token` (unique index): resubmitting the same form creates no second payment and shows "Payment Already Recorded" (AC-7). Recording runs in one transaction with `lockForUpdate` on the subscription; when a `pending_payment` subscription reaches 0 it becomes active, or scheduled when its start is in the future (`SubscriptionService::markFullyPaid()`, AC-5). A subscription on a free plan (price 0) is treated as paid when it is created (D-23). Payments are never edited or deleted (BR-05). The Admin (`void-payment`) voids a payment with a required reason: it stays in the history, marked voided with who and when, stops counting, and the subscription's status never changes (D-17). Balances are computed from confirmed payments only; nothing is stored separately. Money is handled as decimal strings with bcmath, never floats.

**Collect payment (2026-12-09, D-38…D-41)** — When the subscriber owes something, the payments section starts with a "Collect payment" form (amount defaulting to and capped at the total remaining, date, method, optional reference; "Pays the oldest subscriptions first."). `PaymentService::collect()` locks the subscriber row, then the subscriber's subscriptions that aren't cancelled (by `starts_on`, `id`, with the confirmed paid sum), and splits the amount over those that still owe, oldest first. Refused (error bag `collect-payment`): "This subscriber owes nothing.", "Enter an amount greater than zero.", "The payment date can't be in the future.", "The amount is more than the total remaining balance (:amount).", and "The payment date can't be before :date, when a subscription this payment covers was added." (the latest creation day of the subscriptions it touches). Each piece is stored by the same private `storeOn()` as `record()` (same checks, and `markFullyPaid()` when a pending subscription reaches 0); the first piece carries the form token, the others get a new UUID, so a resubmit returns "Payment Already Recorded". Any staff member may collect. `record()` now also locks the subscriber row before the subscription (the same order as `collect()`; marking a renewal paid touches the period before it). Token lookups use `withTrashed()`, since the unique index covers deleted payments. Payments use `SoftDeletes` only so they hide and come back with their subscriber (C.8); they are still never deleted on their own.

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| POST | `subscriptions/{subscription}/payments` | `subscriptions.payments.store` | `PaymentController@store` | `web`, `auth` |
| PATCH | `payments/{payment}/void` | `payments.void` | `PaymentController@void` | `web`, `auth`, `can:void-payment` |
| POST | `subscribers/{subscriber}/payments` | `subscribers.payments.collect` | `PaymentController@collect` ("Payment Collected Successfully" or "Payment Already Recorded" → `subscribers.show`) | `web`, `auth` |

The "Has remaining balance" list is `GET subscriptions?view=balance` (`subscriptions.index`, C.11).

**3. Related Files**
- Enums: `app/Enums/PaymentMethod.php`, `app/Enums/PaymentStatus.php` (`label()` via `__()`).
- Model: `app/Models/Payment.php` (nothing mass-assignable; `money()` normalizes amounts and database sums to 2-decimal strings; `subscription()`, `recorder()`, `voider()`). `Subscription::payments()`, `paidAmount()`, `remainingAmount()`, `canReceivePayment()` (use the `paid_sum` aggregate loaded by `SubscriberService::find()`; NULL means 0, GOTCHA-004). Factory: `database/factories/PaymentFactory.php` (`confirmed()`, `voided()`).
- Service: `app/Services/PaymentService.php` — `record()`, `collect()`, private `storeOn()`, `void()` (one conditional update), `history()` (one query plus recorder/voider), `remainingForSubscriber()`.
- Requests: `app/Http/Requests/Payment/StorePaymentRequest.php` (error bag `payment-{subscription id}`), `CollectPaymentRequest.php` (the same rules; error bag `collect-payment`), `VoidPaymentRequest.php` (re-checks `void-payment`; `void_reason` required, max 500; bag `void-{payment id}`).
- Views: `resources/views/subscribers/partials/payments.blade.php` (total remaining, a form per payable subscription, history with the void control; refusals whose form is no longer drawn show at the top); Paid and Remaining columns in `subscribers/show.blade.php`; the third tab in `subscriptions/index.blade.php`.

**4. Database** — `payments` (see E).

**5. Dependencies** — Subscriptions (C.11), User Accounts (C.4, `void-payment`), Interface Language (C.10). Production PHP needs the **bcmath** extension, declared as `ext-bcmath` in `composer.json` (2026-12-09), so `composer install` refuses a server without it.

**6. Tests** — `tests/Feature/Payment/*`, `tests/Unit/Subscription/SubscriptionPaymentBalanceTest.php`, `tests/Feature/Database/PaymentsTableTest.php`.

---

### C.13 Dashboard

**1. Description** — The page every staff member lands on after login (SM-601, D-30, D-31). **All staff** see six counts, each a link to its list: subscribers (all, active and inactive) → `subscribers.index`; subscriptions ending within 7 days → `subscriptions.index?view=near_expiry`; pending payment, active, frozen and expired → the matching `subscriptions.index` tab. **Admins only** (`view-payment-totals`) also see a "Payments" section: a From/To date filter (default: the first day of the current month to today, `Asia/Jerusalem`), the total received (confirmed payments only, by `paid_on`, both days included; voided payments don't count; payments of a deleted subscriber still count — `Payment::withTrashed()`, D-42 — so a past period's total never changes because someone was deleted later), the number of payments, the split by method (cash, bank transfer, card; 0 when none), and the total still owed over every subscription that isn't cancelled, linking to `subscriptions.index?view=balance`. For an Employee the `from`/`to` parameters are ignored (no validation, no redirect, no 403) and the totals are neither computed nor rendered. For an Admin, an invalid range (one date only, a bad format, or To before From) redirects to `dashboard` with the errors under the fields. No charts and no JavaScript. A deleted subscriber (C.8) and their subscriptions and payments are left out of every count and total (the `SoftDeletes` scope applies to these queries, which go through Eloquent's `toBase()`).

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `dashboard` | `dashboard` | `DashboardController@index` | `web`, `auth`, `verified` |

Near expiry counts day-based subscriptions only; the status counts include hourly ones.

**3. Related Files**
- Controller: `app/Http/Controllers/DashboardController.php` (`index()`; asks the Gate before computing the totals).
- Request: `app/Http/Requests/Dashboard/IndexDashboardRequest.php` (rules only for `view-payment-totals`: `from`/`to` nullable, `Y-m-d`, required together, `to` ≥ `from`; `$redirectRoute = 'dashboard'`).
- Service: `app/Services/DashboardService.php` — `counts()`, `paymentTotals(?from, ?to)`; uses `SubscriptionService::countNearExpiry()` and `SubscriptionService::totalOwed()`. Amounts are decimal strings (`Payment::money()`, `bcadd`).
- View: `resources/views/dashboard.blade.php`. Translations in `lang/ar.json`; `from`/`to` attribute names in `lang/ar/validation.php`.

**4. Database** — Read only, no tables of its own. Queries per page load (Employee: the first three; Admin: all five):
1. `select count(*) from subscribers`.
2. `select status, count(*) as aggregate from subscriptions where status in ('pending_payment','active','frozen','expired') group by status`.
3. Near expiry: `select count(*) from subscriptions where status = 'active' and duration_unit_snapshot = 'days' and ends_on between today and today + 7` (dates bound as Carbon).
4. Payments: `select method, count(*) as payments_count, sum(amount) as total from payments where status = 'confirmed' and paid_on >= :from and paid_on <= :to group by method` (`paid_on` is always midnight, so both days are included). `from`/`to` are bounded to 2000-01-01…2099-12-31.
5. Total owed: `subscriptions` left-joined to `(select subscription_id, sum(amount) as paid_sum from payments where status = 'confirmed' group by subscription_id)`, where `subscriptions.status != 'cancelled'`, summing `price_snapshot − round(coalesce(paid_sum, 0), 2)` when positive, else 0 (no `greatest()`, so it runs on SQLite and PostgreSQL).

**5. Dependencies** — Subscribers (C.8), Subscriptions (C.11, the tabs and the two service methods), Payments (C.12), User Accounts (C.4, the `view-payment-totals` Gate), Interface Language (C.10).

**6. Tests** — `tests/Feature/Dashboard/DashboardTest.php` (counts, near-expiry boundaries, Admin totals and range, validation, Employee sees no money, Arabic, query count), `tests/Feature/Acceptance/AcceptanceCriteriaTest.php` (AC-14 journey; AC-15 over every Gate-protected route), the tab tests in `tests/Feature/Subscription/SubscriptionListTest.php`.

---

## D. Shared Components

| Component | Implementation |
|---|---|
| Authentication | Laravel Breeze (Blade) on the `web` session guard, Eloquent `users` provider. No registration. See C.4. |
| Authorization | Six Admin-only Gates in `app/Providers/AppServiceProvider.php` (`manage-staff`, `manage-plans`, `toggle-subscriber`, `cancel-subscription`, `void-payment`, `view-payment-totals`). Enforced with `can:` middleware and Form Request `authorize()`; in use today: `manage-staff` (C.7), `toggle-subscriber` (C.8), `manage-plans` (C.9), `cancel-subscription` (C.11), `void-payment` (C.12), `view-payment-totals` (C.13, checked in `DashboardController` and `IndexDashboardRequest`, no route middleware). No policies. Delete and restore of staff, plans and subscribers reuse `manage-staff`, `manage-plans` and `toggle-subscriber` (no new Gates). |
| Middleware | `App\Http\Middleware\SetLocale` then `App\Http\Middleware\EnsureUserIsActive`, appended to the `web` group in `bootstrap/app.php`: sets the interface language (C.10), and logs out inactive users on every web request. Otherwise framework defaults. |
| Exception handling | `bootstrap/app.php` renders exceptions as JSON when the path matches `api/*` or the request expects JSON. No `api/*` routes exist yet. |
| Service providers | `app/Providers/AppServiceProvider.php` (Gates in `boot`), registered in `bootstrap/providers.php`. |
| Base controller | `app/Http/Controllers/Controller.php` (empty abstract class). |
| Shared layouts / Blade components | Breeze `resources/views/layouts/app.blade.php` (the single app layout; shows the `success` flash with `role="status"`), `layouts/guest.blade.php`, `layouts/navigation.blade.php`, 13 components in `resources/views/components/` (e.g. `x-input-error`, `x-primary-button`), and `app/View/Components/{AppLayout,GuestLayout}.php`. Fonts through `@fonts`. |
| Common services / actions / repositories | Not implemented. Per-module services only (`app/Services/StaffService.php`, `app/Services/SubscriberService.php`, `app/Services/PlanService.php`). |

---

## E. Database Overview

| Table | Model | Created in | Notes |
|---|---|---|---|
| `users` | `App\Models\User` | `0001_01_01_000000_create_users_table.php`; `role`, `is_active` added in `2026_12_08_000000_add_role_and_is_active_to_users_table.php`; nullable `photo_path` (a path on the `public` disk) added in `2026_12_09_000006_add_photo_path_to_users_table.php`; `deleted_at`, `deleted_by` added in `2026_12_09_000009_add_soft_deletes_to_core_tables.php` | Unique `email` (covers deleted users); `role` enum `admin`/`employee` (default `employee`); `is_active` boolean (default `true`); nullable `deleted_at`; nullable `deleted_by` FK to `users` (restrict) |
| `subscribers` | `App\Models\Subscriber` | `2026_12_08_000001_create_subscribers_table.php` | `full_name`; unique `phone` (16, normalized); nullable unique `email`; nullable `notes` (text); `is_active` boolean (default `true`, indexed); nullable `deleted_at` and `deleted_by` (FK to `users`, restrict) from `2026_12_09_000009_…` (the unique indexes cover deleted subscribers) |
| `plans` | `App\Models\Plan` | `2026_12_08_000002_create_plans_table.php` | Unique `name`; `price` decimal(10,2); `duration_days` unsigned int; nullable `features` (text); `max_freeze_days` unsigned int (default `0`); `is_active` boolean (default `true`, indexed); `duration_unit` enum `days`/`hours` (default `days`) and nullable `duration_hours` unsigned tinyint added in `2026_12_09_000008_add_hourly_duration_to_plans_and_subscriptions.php`; nullable `deleted_at` and `deleted_by` (FK to `users`, restrict) from `2026_12_09_000009_…` (`plans_name_lower_unique` covers deleted plans) |
| `subscriptions` | `App\Models\Subscription` | `2026_12_08_000004_create_subscriptions_table.php` | FKs (restrict on delete) `subscriber_id`, `plan_id`, nullable `previous_subscription_id` (self, set by renewal), `created_by` (users); `price_snapshot` decimal(10,2), `duration_days_snapshot`, `max_freeze_days_snapshot`; `starts_on`, `ends_on` (date); `status` enum of the six statuses; indexes `(status, ends_on)` and `(subscriber_id, status)`; added in `2026_12_09_000008_…`: `duration_unit_snapshot` enum `days`/`hours` (default `days`), nullable `duration_hours_snapshot` unsigned tinyint, nullable `starts_at` / `ends_at` (datetime, hourly only), indexes `(status, starts_at)` and `(status, ends_at)`; nullable `deleted_at` from `2026_12_09_000009_…` (set only with the subscriber) |
| `subscription_freezes` | `App\Models\SubscriptionFreeze` | `2026_12_09_000005_create_subscription_freezes_table.php` | FKs (restrict) `subscription_id`, `performed_by` (users), nullable `unfrozen_by` (users); `starts_on`, `ends_on` (planned last day, inclusive) date; `days` unsigned int (planned days while planned or running, actual days once ended, 0 when cancelled); `status` enum (planned, running, ended, cancelled); nullable `reason` (500), `unfrozen_on`; indexes `(subscription_id, status)`, `(status, starts_on)`, `(status, ends_on)`; nullable `deleted_at` from `2026_12_09_000009_…` (set only with the subscriber) |
| `payments` | `App\Models\Payment` | `2026_12_09_000004_create_payments_table.php` | FKs (restrict) `subscription_id`, `recorded_by`, nullable `voided_by` (users); `amount` decimal(10,2); `paid_on` date; `method` enum (cash, bank_transfer, card); nullable `reference` (100); unique `form_token`; `status` enum (confirmed, voided); nullable `voided_at`, `void_reason`; index `(subscription_id, status)`; nullable `deleted_at` from `2026_12_09_000009_…` (set only with the subscriber; `form_token` stays unique across deleted rows) |
| `password_reset_tokens` | — | `0001_01_01_000000_create_users_table.php` | Primary key `email`; used by the Breeze password reset |
| `sessions` | — | same | `user_id` indexed, no FK constraint |
| `cache`, `cache_locks` | — | `0001_01_01_000001_create_cache_table.php` | Database cache store |
| `jobs`, `job_batches`, `failed_jobs` | — | `0001_01_01_000002_create_jobs_table.php` | Database queue |

Relationships: `Subscriber::subscriptions()`, `Subscription::subscriber()` / `plan()`. Foreign keys exist on `subscriptions`, `subscription_freezes` and `payments`, and `deleted_by` on `users`, `plans` and `subscribers`; `sessions.user_id` has none. On SQLite, `deleted_by` is added with a plain `ALTER TABLE … ADD COLUMN … REFERENCES` (GOTCHA-007).

```mermaid
erDiagram
    users ||--o{ sessions : "user_id (logical, no FK)"
    users {
        bigint id PK
        string email UK
        enum role
        boolean is_active
    }
    sessions {
        string id PK
        bigint user_id
    }
```

---

## F. Routes Overview

Output of `php artisan route:list`:

| Feature | Method | URI | Name | Handler |
|---|---|---|---|---|
| Root redirect | GET, HEAD | `/` | — | `Route::redirect` → `/login` (`routes/web.php:12`) |
| Interface language | POST | `locale` | `locale.update` | `LocaleController` |
| Dashboard | GET, HEAD | `dashboard` | `dashboard` | `DashboardController@index` |
| User accounts | GET, HEAD / PATCH | `profile` | `profile.edit` / `profile.update` | `ProfileController` |
| User accounts | various | `login`, `logout`, `forgot-password`, `reset-password`, `verify-email`, `email/verification-notification`, `confirm-password`, `password` | see C.4 | `Auth\*` controllers (`routes/auth.php`) |
| Staff management | GET, HEAD | `staff` | `staff.index` | `StaffController@index` |
| Staff management | GET, HEAD | `staff/create` | `staff.create` | `StaffController@create` |
| Staff management | POST | `staff` | `staff.store` | `StaffController@store` |
| Staff management | PATCH | `staff/{user}/deactivate` | `staff.deactivate` | `StaffController@deactivate` |
| Staff management | PATCH | `staff/{user}/activate` | `staff.activate` | `StaffController@activate` |
| Staff management | DELETE | `staff/{user}` | `staff.destroy` | `StaffController@destroy` |
| Staff management | PATCH | `staff/{user}/restore` | `staff.restore` | `StaffController@restore` |
| Subscribers | GET, HEAD / POST | `subscribers` | `subscribers.index` / `subscribers.store` | `SubscriberController@index` / `@store` |
| Subscribers | GET, HEAD | `subscribers/create` | `subscribers.create` | `SubscriberController@create` |
| Subscribers | GET, HEAD / PUT, PATCH | `subscribers/{subscriber}` | `subscribers.show` / `subscribers.update` | `SubscriberController@show` / `@update` |
| Subscribers | GET, HEAD | `subscribers/{subscriber}/edit` | `subscribers.edit` | `SubscriberController@edit` |
| Subscribers | PATCH | `subscribers/{subscriber}/activate` | `subscribers.activate` | `SubscriberController@activate` |
| Subscribers | PATCH | `subscribers/{subscriber}/deactivate` | `subscribers.deactivate` | `SubscriberController@deactivate` |
| Subscribers | DELETE | `subscribers/{subscriber}` | `subscribers.destroy` | `SubscriberController@destroy` |
| Subscribers | PATCH | `subscribers/{subscriber}/restore` | `subscribers.restore` | `SubscriberController@restore` |
| Plans | GET, HEAD / POST | `plans` | `plans.index` / `plans.store` | `PlanController@index` / `@store` |
| Plans | GET, HEAD | `plans/create` | `plans.create` | `PlanController@create` |
| Plans | GET, HEAD / PUT, PATCH | `plans/{plan}` | `plans.show` / `plans.update` | `PlanController@show` / `@update` |
| Plans | GET, HEAD | `plans/{plan}/edit` | `plans.edit` | `PlanController@edit` |
| Plans | PATCH | `plans/{plan}/activate` | `plans.activate` | `PlanController@activate` |
| Plans | PATCH | `plans/{plan}/deactivate` | `plans.deactivate` | `PlanController@deactivate` |
| Plans | DELETE | `plans/{plan}` | `plans.destroy` | `PlanController@destroy` |
| Plans | PATCH | `plans/{plan}/restore` | `plans.restore` | `PlanController@restore` |
| Subscriptions | GET, HEAD | `subscriptions` | `subscriptions.index` | `SubscriptionController@index` |
| Subscriptions | GET, HEAD / POST | `subscribers/{subscriber}/subscriptions/create`, `subscribers/{subscriber}/subscriptions` | `subscribers.subscriptions.create` / `.store` | `SubscriptionController@create` / `@store` |
| Subscriptions | PATCH | `subscriptions/{subscription}/cancel` | `subscriptions.cancel` | `SubscriptionController@cancel` |
| Subscriptions (freeze) | POST | `subscriptions/{subscription}/freezes` | `subscriptions.freezes.store` | `SubscriptionFreezeController@store` |
| Subscriptions (freeze) | PATCH | `freezes/{freeze}/unfreeze` | `freezes.unfreeze` | `SubscriptionFreezeController@unfreeze` |
| Subscriptions (renewal) | POST | `subscriptions/{subscription}/renew` | `subscriptions.renew` | `SubscriptionController@renew` |
| Payments | POST | `subscriptions/{subscription}/payments` | `subscriptions.payments.store` | `PaymentController@store` |
| Payments | PATCH | `payments/{payment}/void` | `payments.void` | `PaymentController@void` |
| Payments | POST | `subscribers/{subscriber}/payments` | `subscribers.payments.collect` | `PaymentController@collect` |
| Health check | GET, HEAD | `up` | — | `Illuminate\Foundation` health route |
| File serving | GET, HEAD | `storage/{path}` | `storage.local` | `Illuminate\Filesystem\ServeFile` |
| File upload | PUT | `storage/{path}` | `storage.local.upload` | `Illuminate\Filesystem\ReceiveFile` |

API routes: Not implemented (`routes/api.php` does not exist). There are no `register` routes and no `DELETE /profile` route (405).

---

## G. Dependencies & Technical Requirements

**Runtime**
- PHP `^8.3`, with `pdo_pgsql` for PostgreSQL (enabled on the dev machine).
- Laravel `^13.17`.
- Node.js: no `engines` field in `package.json` (Not found). Node 22.23.2 / npm 10.9.8 are installed on the dev machine. `node_modules` and `public/build` are not present yet.
- PostgreSQL server (connection settings in `.env`).

**Composer packages** (`composer.json`, locked version in brackets)
- Required: `laravel/framework` (v13.45.0), `laravel/tinker` (v3.2.0).
- Dev: `fakerphp/faker` (v1.24.1), `laravel/breeze` (`^2.4`), `laravel/pail` (v1.3.0), `laravel/pao` (v1.1.6), `laravel/pint` (v1.32.3), `mockery/mockery` (1.6.15), `nunomaduro/collision` (v8.9.6), `phpunit/phpunit` (12.5.47).

**NPM packages** (`package.json`)
- Dev: `vite` `^8.0.0`, `laravel-vite-plugin` `^3.1`, `tailwindcss` `^4.0.0` (4.3.5 resolved), `@tailwindcss/vite` `^4.0.0`, `@tailwindcss/forms` `^0.5.2`, `alpinejs` `^3.4.2`, `concurrently` `^10.0.3`.
- Optional: `@laravel/multiplex` `^0.4.1` (used by `php artisan dev`).

**Environment variables** (names only; from `.env.example`)
- App: `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`, `BCRYPT_ROUNDS`
- Logging: `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`
- Database: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- Session / cache / queue / broadcast / filesystem: `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `CACHE_STORE`, `QUEUE_CONNECTION`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`
- Redis / Memcached (not used by the current drivers): `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`, `MEMCACHED_HOST`
- Mail: `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`
- AWS (unused `s3` disk): `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT`
- Frontend: `VITE_APP_NAME`
- Admin seeder: `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` (read through `config/auth.php` `seed_admin`; blank `ADMIN_PASSWORD` after the first seed)

The config files read many more optional variables (Postmark, Resend, Slack, SQS, DynamoDB, etc.). None of them is used by app code.

**External services and integrations** — None are used. `config/services.php` has the default Postmark / Resend / SES / Slack entries but nothing calls them. Bunny Fonts serves `Instrument Sans` at build time through the Vite fonts helper.

---

## H. Architecture & Feature Relationships

```mermaid
flowchart LR
    Browser -->|GET /| Web["web middleware group"]
    Web --> Root["Route::redirect / → /login"] --> Login["auth/login.blade.php"]
    Login -.->|"@vite"| Vite["resources/css/app.css + resources/js/app.js"]
    Web --> Sessions[("sessions table")]
    Monitor["Uptime monitor"] -->|GET /up| Health["Framework health route"]
    Signed["Signed URL client"] -->|GET/PUT storage/path| Files["ServeFile / ReceiveFile"] --> Disk[("storage/app/private")]
    CLI["php artisan"] --> Inspire["inspire command"]
    User["App\\Models\\User"] --> Users[("users table")]
    AuthCfg["config/auth.php"] -.-> User
    Web --> Active["EnsureUserIsActive"]
    Active --> Login["Breeze auth routes"] --> User
    Active --> Staff["/staff (auth + can:manage-staff)"] --> StaffSvc["StaffService"] --> User
    Gates["Gates (AppServiceProvider)"] -.-> Staff
```

Web requests depend on the session store (the `sessions` table under the database driver) and pass through `EnsureUserIsActive`. User Accounts (auth, roles, Gates) is the base that Staff Management and all later modules depend on.

---

## I. Missing or Incomplete Areas

**Verified (checked in source or by running commands)**
1. **No domain features:** no space, room, booking or similar models, migrations, routes, controllers or views exist.
2. **Authentication (resolved 2026-12-08):** Breeze login is wired up. Registration is closed on purpose. The `verified` middleware on `dashboard` has no effect because `User` doesn't implement `MustVerifyEmail` (decision pending).
3. **Authorization:** Gates exist (Admin-only); no policies yet. Staff management lacks edit, reactivate and add/promote Admin.
4. **Foreign keys:** only `subscriptions` has them; `sessions.user_id` has no FK constraint.
5. **Unused infrastructure:** the queue tables exist with no Job classes, the cache tables exist with no cache usage, and the signed-URL storage routes are unused.
6. **Tests:** User Accounts, Staff Management, Subscribers, Plans, Interface Language, Subscriptions and Payments are covered: 540 tests passing on 2026-12-09 (full suite), including one acceptance test per AC-1…AC-15 (`tests/Feature/Acceptance/AcceptanceCriteriaTest.php`). The health check has no test.
7. **Test database differs from the target:** `phpunit.xml` uses in-memory SQLite while the app targets PostgreSQL, so Postgres-specific behaviour is not covered by tests.
8. **Test command:** on the dev machine (Windows, XAMPP PHP), `php artisan test` ran past 2 minutes without finishing, while `vendor/bin/phpunit` passed. The feature test alone took about 19 s. `CLAUDE.md` now says to use `vendor/bin/phpunit`, but the `composer test` script still calls `php artisan test`.
9. **Frontend build:** `npm install` and `npm run build` ran on 2026-12-08 (Tailwind 4.3.5). Visual QA of the Breeze pages after the Tailwind v4 class renames was not done.
10. **Leftover scaffold config:** `composer.json` allows the `pestphp/pest-plugin` Composer plugin although Pest is not installed. `README.md` is the stock Laravel README.
11. **Boost setup instructions:** `AGENTS.md` still contains the Laravel Boost bootstrap instructions. Boost is not installed.

**Not verified / assumptions**
- The cause of the slow `php artisan test` run was not investigated.
- The PostgreSQL connection was not tested (no migration has been run against Postgres, including the `role` enum `CHECK` from Phase 0).
- The 200 RPS load target was not measured (see `docs/foundation/2026-12-08-performance-phase-0-foundation.md`).
- The Node.js version Vite 8 needs was not checked, because `node_modules` is not installed.
