# Feature Documentation — Space Management System

> Generated on 2026-12-08 by reading the source at commit `e011315`. Each statement was checked against the code, `php artisan route:list` or `composer.lock`, unless the text says otherwise.
>
> **Key finding:** the repository is still the stock `laravel/laravel` skeleton. **No space-management business features are implemented yet.** This document covers what the scaffold actually provides, so future work can start from an accurate baseline.

---

## A. Project Overview

| Topic | Details |
|---|---|
| Purpose | Space Management System (taken from `CLAUDE.md`). The business domain is not implemented yet. |
| Backend | PHP `^8.3` (8.4.27 on the dev machine), Laravel `^13.17` (locked to v13.45.0) |
| Architecture | Laravel 11+ slim application structure: routing, middleware and exception handling are configured in `bootstrap/app.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`. |
| Database | PostgreSQL is the target (`CLAUDE.md`, `.env.example`). Tests use in-memory SQLite (`phpunit.xml`). |
| Frontend | Blade + Vite `^8` + Tailwind CSS `^4` (through `@tailwindcss/vite`). `resources/js/app.js` is empty. |
| Testing | PHPUnit `^12.5` (locked to 12.5.47). Pest is not installed. |
| Important dependencies | `laravel/tinker`; dev: `laravel/pint`, `laravel/pail`, `laravel/pao`, `fakerphp/faker`, `mockery/mockery`, `nunomaduro/collision` |

---

## B. Feature Inventory

| Feature | Description | Status | Main Files |
|---|---|---|---|
| Welcome page | Static landing page at `/` | Implemented (stock Laravel page) | `routes/web.php`, `resources/views/welcome.blade.php` |
| Health check | Framework endpoint that reports whether the app boots | Implemented (framework) | `bootstrap/app.php` |
| Private file serving / upload via signed URLs | Framework routes for the `local` disk, enabled by `'serve' => true` | Implemented (framework, unused by app code) | `config/filesystems.php` |
| User accounts (data layer only) | `User` model, `users` table, factory and seeder. No login, registration or user UI. | Partially Implemented | `app/Models/User.php`, `database/migrations/0001_01_01_000000_create_users_table.php` |
| Database-backed sessions, cache and queue | Tables and config so sessions, cache and queued jobs use the database | Implemented (infrastructure only) | `database/migrations/*`, `config/session.php`, `config/cache.php`, `config/queue.php` |
| `inspire` console command | Artisan command that prints a quote | Implemented (stock) | `routes/console.php` |
| Space management domain | Spaces, bookings, etc. | Not implemented (no code, routes, models or tables) | — |

No features are marked **Planned**: the project names none explicitly beyond its title.

---

## C. Detailed Feature Documentation

### C.1 Welcome Page

**1. Description**
Renders the default Laravel welcome page. It has no business logic. The page is built so it can show Log in / Register / Dashboard links, but only when routes named `login` and `register` exist. They don't, so the links are never shown.

**2. Routes**

| Method | URI | Route Name | Controller | Middleware |
|---|---|---|---|---|
| GET, HEAD | `/` | Not named | Closure in `routes/web.php` | `web` group |

**3. Related Files**
- Controllers: none (closure route).
- Models: none.
- Views / Components: `resources/views/welcome.blade.php` — full-page view. It loads `@vite(['resources/css/app.css', 'resources/js/app.js'])` when `public/build/manifest.json` or `public/hot` exists; otherwise it uses a large inline Tailwind stylesheet. It uses `Route::has('login')`, `Route::has('register')`, `@auth` and `config('app.name')`.
- Requests / Validation: Not implemented.
- Services / Actions: Not implemented.
- JavaScript / CSS: `resources/css/app.css` (Tailwind import plus the `Instrument Sans` font), `resources/js/app.js` (empty).
- Tests: `tests/Feature/ExampleTest.php`.
- Other: `vite.config.js`.

**4. Database** — None.

**5. Technical Stack** — Blade, Vite, Tailwind CSS 4, the Bunny Fonts helper from `laravel-vite-plugin/fonts`.

**6. Workflow**
Browser `GET /` → `web` middleware group (session, cookies, CSRF) → closure → `view('welcome')` → HTML response.

**7. Dependencies** — Session middleware, so the `sessions` table must exist when `SESSION_DRIVER=database`. Vite assets are optional because of the inline-CSS fallback.

**8. Tests** — `tests/Feature/ExampleTest.php::test_the_application_returns_a_successful_response` checks that `GET /` returns 200.

---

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

### C.4 User Accounts (Data Layer Only)

**1. Description** — The `User` Eloquent model and its table exist, and `config/auth.php` sets up a `web` session guard backed by the `users` Eloquent provider. **There are no login, registration, password reset, email verification or profile routes, controllers or views.** The `MustVerifyEmail` interface is commented out in the model.

**2. Routes** — Not implemented.

**3. Related Files**
- Models: `app/Models/User.php` — extends `Illuminate\Foundation\Auth\User`; uses `HasFactory` and `Notifiable`; `#[Fillable(['name', 'email', 'password'])]`; `#[Hidden(['password', 'remember_token'])]`; casts `email_verified_at` to datetime and `password` to hashed.
- Controllers / Views / Requests / Services: Not implemented.
- Other:
  - `database/factories/UserFactory.php` — fake name and unique email, verified by default, password `password` hashed once and reused; `unverified()` state.
  - `database/seeders/DatabaseSeeder.php` — creates one user named `Test User` (`test@example.com`).
  - `config/auth.php` — `web` guard, `users` provider, `users` password broker using the `password_reset_tokens` table.

**4. Database**
- `users`: `id`, `name`, `email` (unique), `email_verified_at` (nullable), `password`, `remember_token`, `timestamps`.
- `password_reset_tokens`: `email` (primary key), `token`, `created_at`. No code uses it yet.
- `sessions.user_id` refers to users logically, but it is **not** a foreign key constraint (`foreignId()->nullable()->index()` without `constrained()`).
- Relationships: none defined on `User`.

**5. Technical Stack** — Eloquent, Laravel Auth (configured but not wired to any route), Faker for factories.

**6. Workflow** — No user-facing flow. Records can only be created through seeders, factories or Tinker.

**7. Dependencies** — Database. Notifications (the `Notifiable` trait) would use the mail config, which defaults to the `log` mailer in `.env.example`.

**8. Tests** — None.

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

## D. Shared Components

| Component | Implementation |
|---|---|
| Authentication | Configured only (`config/auth.php`: `web` session guard, Eloquent `users` provider). No routes or middleware use it. |
| Authorization | Not implemented (no policies, gates or `can` middleware). |
| Middleware | Framework defaults only. `bootstrap/app.php` has an empty `withMiddleware` callback, and `app/Http/Middleware` does not exist. |
| Exception handling | `bootstrap/app.php` renders exceptions as JSON when the path matches `api/*` or the request expects JSON. No `api/*` routes exist yet. |
| Service providers | `app/Providers/AppServiceProvider.php` (empty `register`/`boot`), registered in `bootstrap/providers.php`. |
| Base controller | `app/Http/Controllers/Controller.php` (empty abstract class). |
| Shared layouts / Blade components | Not implemented (only `welcome.blade.php`; no `layouts/` or `components/`). |
| Common services / actions / repositories | Not implemented. |

---

## E. Database Overview

| Table | Model | Created in | Notes |
|---|---|---|---|
| `users` | `App\Models\User` | `0001_01_01_000000_create_users_table.php` | Unique `email` |
| `password_reset_tokens` | — | same | Primary key `email`; unused |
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
| Welcome page | GET, HEAD | `/` | — | Closure (`routes/web.php:5`) |
| Health check | GET, HEAD | `up` | — | `Illuminate\Foundation` health route |
| File serving | GET, HEAD | `storage/{path}` | `storage.local` | `Illuminate\Filesystem\ServeFile` |
| File upload | PUT | `storage/{path}` | `storage.local.upload` | `Illuminate\Filesystem\ReceiveFile` |

API routes: Not implemented (`routes/api.php` does not exist).

---

## G. Dependencies & Technical Requirements

**Runtime**
- PHP `^8.3`, with `pdo_pgsql` for PostgreSQL (enabled on the dev machine).
- Laravel `^13.17`.
- Node.js: no `engines` field in `package.json` (Not found). Node 22.23.2 / npm 10.9.8 are installed on the dev machine. `node_modules` and `public/build` are not present yet.
- PostgreSQL server (connection settings in `.env`).

**Composer packages** (`composer.json`, locked version in brackets)
- Required: `laravel/framework` (v13.45.0), `laravel/tinker` (v3.2.0).
- Dev: `fakerphp/faker` (v1.24.1), `laravel/pail` (v1.3.0), `laravel/pao` (v1.1.6), `laravel/pint` (v1.32.3), `mockery/mockery` (1.6.15), `nunomaduro/collision` (v8.9.6), `phpunit/phpunit` (12.5.47).

**NPM packages** (`package.json`)
- Dev: `vite` `^8.0.0`, `laravel-vite-plugin` `^3.1`, `tailwindcss` `^4.0.0`, `@tailwindcss/vite` `^4.0.0`, `concurrently` `^10.0.3`.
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

The config files read many more optional variables (Postmark, Resend, Slack, SQS, DynamoDB, etc.). None of them is used by app code.

**External services and integrations** — None are used. `config/services.php` has the default Postmark / Resend / SES / Slack entries but nothing calls them. Bunny Fonts serves `Instrument Sans` at build time through the Vite fonts helper.

---

## H. Architecture & Feature Relationships

```mermaid
flowchart LR
    Browser -->|GET /| Web["web middleware group"]
    Web --> Closure["routes/web.php closure"] --> Welcome["welcome.blade.php"]
    Welcome -.->|"@vite if built"| Vite["resources/css/app.css + resources/js/app.js"]
    Web --> Sessions[("sessions table")]
    Monitor["Uptime monitor"] -->|GET /up| Health["Framework health route"]
    Signed["Signed URL client"] -->|GET/PUT storage/path| Files["ServeFile / ReceiveFile"] --> Disk[("storage/app/private")]
    CLI["php artisan"] --> Inspire["inspire command"]
    User["App\\Models\\User"] --> Users[("users table")]
    AuthCfg["config/auth.php"] -.-> User
```

The pieces are mostly independent. The only runtime link is that web requests depend on the session store, which uses the `sessions` table under the database driver. The `User` model is connected to auth through config only; no request path uses it.

---

## I. Missing or Incomplete Areas

**Verified (checked in source or by running commands)**
1. **No domain features:** no space, room, booking or similar models, migrations, routes, controllers or views exist.
2. **Authentication is not wired up:** auth config, the `users` / `password_reset_tokens` tables and the `User` model exist, but there are no login, registration, password reset or email verification routes. The welcome page's auth links stay hidden because `Route::has('login')` is false. It also links to `/dashboard`, which does not exist.
3. **No authorization layer:** no policies, gates, Form Requests or custom middleware.
4. **No relationships or foreign key constraints:** `sessions.user_id` has no FK constraint.
5. **Unused infrastructure:** the queue tables exist with no Job classes, the cache tables exist with no cache usage, and the signed-URL storage routes are unused. `resources/js/app.js` is empty.
6. **Minimal tests:** only `tests/Unit/ExampleTest.php` (`assertTrue(true)`) and `tests/Feature/ExampleTest.php` (`GET /` returns 200). The health check, user factory and seeder have no tests.
7. **Test database differs from the target:** `phpunit.xml` uses in-memory SQLite while the app targets PostgreSQL, so Postgres-specific behaviour is not covered by tests.
8. **Test command:** on the dev machine (Windows, XAMPP PHP), `php artisan test` ran past 2 minutes without finishing, while `vendor/bin/phpunit` passed. The feature test alone took about 19 s. `CLAUDE.md` now says to use `vendor/bin/phpunit`, but the `composer test` script still calls `php artisan test`.
9. **Frontend not built:** `node_modules` and `public/build` are missing, so the welcome page uses its inline-CSS fallback until `npm install && npm run build` is run.
10. **Leftover scaffold config:** `composer.json` allows the `pestphp/pest-plugin` Composer plugin although Pest is not installed. `README.md` is the stock Laravel README.
11. **Boost setup instructions:** `AGENTS.md` still contains the Laravel Boost bootstrap instructions. Boost is not installed.

**Not verified / assumptions**
- The cause of the slow `php artisan test` run was not investigated.
- The PostgreSQL connection was not tested (no migration has been run against Postgres).
- The Node.js version Vite 8 needs was not checked, because `node_modules` is not installed.
