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
| Staff management | Admin lists staff, creates employees, deactivates employees | Implemented (no edit, reactivate or admin promotion) | `app/Http/Controllers/StaffController.php`, `app/Services/StaffService.php`, `resources/views/staff/*` |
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

**1. Description** — Staff-only authentication through **Laravel Breeze** (Blade stack), on the `web` session guard. Login, logout, password reset, email verification, password confirmation, profile edit and password change exist. **Registration is closed** (no register routes) and **profile self-delete was removed** (`DELETE /profile` → 405). Users have a `role` (`UserRole` enum: `admin`, `employee`) and an `is_active` flag. Six Admin-only Gates are defined. Inactive users can't log in, and an inactive user who still has a session is logged out on the next request. The first Admin is created by `AdminSeeder`. The `MustVerifyEmail` interface is still commented out in the model.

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
| GET, HEAD | `dashboard` | `dashboard` | Closure (`routes/web.php:11`) | `web`, `auth`, `verified` |
| GET, HEAD | `profile` | `profile.edit` | `ProfileController@edit` | `web`, `auth` |
| PATCH | `profile` | `profile.update` | `ProfileController@update` | `web`, `auth` |

**3. Related Files**
- Models: `app/Models/User.php` — `#[Fillable(['name', 'email', 'password'])]` (`role` and `is_active` are **not** fillable); `#[Hidden(['password', 'remember_token'])]`; casts `email_verified_at` (datetime), `password` (hashed), `role` (`UserRole`), `is_active` (boolean); `isAdmin()`.
- Enums: `app/Enums/UserRole.php` (`Admin = 'admin'`, `Employee = 'employee'`).
- Controllers: `app/Http/Controllers/Auth/*` (8 Breeze controllers), `app/Http/Controllers/ProfileController.php` (`edit`, `update`).
- Requests: `app/Http/Requests/Auth/LoginRequest.php` (attempts with `is_active => true`, so an inactive user gets the generic `auth.failed` error), `app/Http/Requests/ProfileUpdateRequest.php`.
- Middleware: `app/Http/Middleware/EnsureUserIsActive.php`, appended to the `web` group in `bootstrap/app.php:16`.
- Gates: `app/Providers/AppServiceProvider.php:24-29`.
- Views: `resources/views/auth/*` (login, forgot-password, reset-password, verify-email, confirm-password), `resources/views/profile/*`, `resources/views/dashboard.blade.php`, the layouts and components (see D).
- Other:
  - `database/factories/UserFactory.php` — fake name and unique email, verified, password `password` hashed once and reused, `role` employee, `is_active` true; states `unverified()`, `admin()`, `employee()`, `inactive()`.
  - `database/seeders/AdminSeeder.php` — creates the first Admin from `config('auth.seed_admin')`; called by `database/seeders/DatabaseSeeder.php` (no test user is seeded any more).
  - `config/auth.php` — `web` guard, `users` provider, `users` password broker, and the `seed_admin` key (`ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`).

**4. Database**
- `users`: `id`, `name`, `email` (unique), `email_verified_at` (nullable), `password`, `remember_token`, `timestamps`, `role` (enum `admin`/`employee`, default `employee`), `is_active` (boolean, default `true`). The last two come from `2026_12_08_000000_add_role_and_is_active_to_users_table.php`.
- `password_reset_tokens`: `email` (primary key), `token`, `created_at`. Used by the Breeze password reset.
- `sessions.user_id` refers to users logically, but it is **not** a foreign key constraint (`foreignId()->nullable()->index()` without `constrained()`).
- Relationships: none defined on `User`.

**5. Technical Stack** — Laravel Breeze (Blade), Laravel Auth (`web` session guard), Gates, Eloquent, PHP enum cast, Faker for factories.

**6. Workflow**
- Login: `POST /login` → `LoginRequest::authenticate()` (rate-limited, `is_active => true`) → session regenerated → redirect to `dashboard`.
- Every web request: `web` group → `EnsureUserIsActive` → if the user is inactive: logout, invalidate the session, regenerate the CSRF token, redirect to `login` with "Your account is inactive.". No extra queries (it uses the already-resolved user).
- First Admin: `php artisan db:seed` → `AdminSeeder` → throws a `RuntimeException` for missing keys, an invalid email or a weak password; lowercases the email; does nothing (warning) if the email already exists.

**7. Dependencies** — Database, sessions (C.5). Password reset and verification emails use the mail config (`log` mailer in `.env.example`). The Gates are used by Staff Management (C.7) and reserved for later phases (`manage-plans`, `toggle-subscriber`, `cancel-subscription`, `void-payment`, `view-payment-totals`).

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

**1. Description** — The Admin manages staff accounts: a paginated list of all users, creating an Employee, and deactivating an Employee. New accounts are always active Employees; the role never comes from input. Only Employees can be deactivated, and never yourself. Editing staff, reactivation and adding or promoting an Admin are **not implemented**.

**2. Routes** — `routes/web.php:20-23`:

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `staff` | `staff.index` | `StaffController@index` | `web`, `auth`, `can:manage-staff` |
| GET, HEAD | `staff/create` | `staff.create` | `StaffController@create` | `web`, `auth`, `can:manage-staff` |
| POST | `staff` | `staff.store` | `StaffController@store` | `web`, `auth`, `can:manage-staff` |
| PATCH | `staff/{user}/deactivate` | `staff.deactivate` | `StaffController@deactivate` | `web`, `auth`, `can:manage-staff` |

**3. Related Files**
- Controller: `app/Http/Controllers/StaffController.php` (thin).
- Service: `app/Services/StaffService.php` — `paginate()` (30 per page, `latest('id')`, selects `id`, `name`, `email`, `role`, `is_active`), `create()` (sets `role` = Employee and `is_active` = true explicitly), `deactivate()`.
- Requests: `app/Http/Requests/Staff/StoreStaffRequest.php` (re-checks `manage-staff`; `name`, `email` lowercase and unique, `password` confirmed with `Password::defaults()`), `app/Http/Requests/Staff/DeactivateStaffRequest.php` (`manage-staff`, target is an Employee, target isn't yourself; otherwise 403).
- Views: `resources/views/staff/index.blade.php` (table, empty state, Deactivate button with a confirm dialog), `resources/views/staff/create.blade.php`. The "Staff" menu link in `resources/views/layouts/navigation.blade.php` is behind `@can('manage-staff')`.

**4. Database** — `users` (see C.4). No new tables. Single writes, no transaction.

**5. Technical Stack** — Blade with Breeze components, Form Requests, a service, a Gate.

**6. Workflow** — `POST /staff` → `web` + `EnsureUserIsActive` → `auth` → `can:manage-staff` → `StoreStaffRequest` → `StaffController@store` → `StaffService::create()` → redirect to `staff.index` with "Employee Created Successfully". `PATCH /staff/{user}/deactivate` follows the same path with `DeactivateStaffRequest` → `StaffService::deactivate()` → "Employee Deactivated Successfully"; the deactivated user is logged out on their next request (C.4).

**7. Dependencies** — User Accounts (C.4): the `User` model, the `manage-staff` Gate, `EnsureUserIsActive`, the Breeze layout.

**8. Tests** — `tests/Feature/Staff/StaffManagementTest.php`.

---

## D. Shared Components

| Component | Implementation |
|---|---|
| Authentication | Laravel Breeze (Blade) on the `web` session guard, Eloquent `users` provider. No registration. See C.4. |
| Authorization | Six Admin-only Gates in `app/Providers/AppServiceProvider.php:24-29` (`manage-staff`, `manage-plans`, `toggle-subscriber`, `cancel-subscription`, `void-payment`, `view-payment-totals`). Enforced with `can:` middleware and Form Request `authorize()`. No policies. |
| Middleware | `App\Http\Middleware\EnsureUserIsActive`, appended to the `web` group in `bootstrap/app.php:16`: logs out inactive users on every web request. Otherwise framework defaults. |
| Exception handling | `bootstrap/app.php` renders exceptions as JSON when the path matches `api/*` or the request expects JSON. No `api/*` routes exist yet. |
| Service providers | `app/Providers/AppServiceProvider.php` (Gates in `boot`), registered in `bootstrap/providers.php`. |
| Base controller | `app/Http/Controllers/Controller.php` (empty abstract class). |
| Shared layouts / Blade components | Breeze `resources/views/layouts/app.blade.php` (the single app layout; shows the `success` flash with `role="status"`), `layouts/guest.blade.php`, `layouts/navigation.blade.php`, 13 components in `resources/views/components/` (e.g. `x-input-error`, `x-primary-button`), and `app/View/Components/{AppLayout,GuestLayout}.php`. Fonts through `@fonts`. |
| Common services / actions / repositories | Not implemented. Per-module services only (`app/Services/StaffService.php`). |

---

## E. Database Overview

| Table | Model | Created in | Notes |
|---|---|---|---|
| `users` | `App\Models\User` | `0001_01_01_000000_create_users_table.php`; `role`, `is_active` added in `2026_12_08_000000_add_role_and_is_active_to_users_table.php` | Unique `email`; `role` enum `admin`/`employee` (default `employee`); `is_active` boolean (default `true`) |
| `password_reset_tokens` | — | `0001_01_01_000000_create_users_table.php` | Primary key `email`; used by the Breeze password reset |
| `sessions` | — | same | `user_id` indexed, no FK constraint |
| `cache`, `cache_locks` | — | `0001_01_01_000001_create_cache_table.php` | Database cache store |
| `jobs`, `job_batches`, `failed_jobs` | — | `0001_01_01_000002_create_jobs_table.php` | Database queue |

Relationships: **none** are defined in models, and no foreign key constraints exist in migrations.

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
| Welcome page | GET, HEAD | `/` | — | Closure (`routes/web.php:7`) |
| User accounts | GET, HEAD | `dashboard` | `dashboard` | Closure (`routes/web.php:11`) |
| User accounts | GET, HEAD / PATCH | `profile` | `profile.edit` / `profile.update` | `ProfileController` |
| User accounts | various | `login`, `logout`, `forgot-password`, `reset-password`, `verify-email`, `email/verification-notification`, `confirm-password`, `password` | see C.4 | `Auth\*` controllers (`routes/auth.php`) |
| Staff management | GET, HEAD | `staff` | `staff.index` | `StaffController@index` |
| Staff management | GET, HEAD | `staff/create` | `staff.create` | `StaffController@create` |
| Staff management | POST | `staff` | `staff.store` | `StaffController@store` |
| Staff management | PATCH | `staff/{user}/deactivate` | `staff.deactivate` | `StaffController@deactivate` |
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
4. **No relationships or foreign key constraints:** `sessions.user_id` has no FK constraint.
5. **Unused infrastructure:** the queue tables exist with no Job classes, the cache tables exist with no cache usage, and the signed-URL storage routes are unused.
6. **Tests:** User Accounts and Staff Management are covered (76 tests passing on 2026-12-08). The health check has no test.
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
