# Architecture — Space Management System

> Written on 2026-12-08 from the code at commit `e011315` plus uncommitted docs and config. This is the main architecture reference for new modules. Feature inventory: [`docs/FEATURE.md`](FEATURE.md).

## How to read this document

The project is still the stock Laravel 13 scaffold: **no business module exists yet.** So every rule below carries one of these labels:

| Label | Meaning |
|---|---|
| **Established** | Exists in the code today and is used consistently. Copy it. |
| **Adopted standard** | Decided by the project owner (templates in [`.claude/agents/coding-agent.md`](../.claude/agents/coding-agent.md), rules in [`CLAUDE.md`](../CLAUDE.md)) but **not yet in the code**. New modules must follow it; the first module will make it real. |
| **Variation** | Two accepted ways to do the same thing. |
| **Inconsistency** | A known mismatch to keep in mind. See [§16](#16-known-inconsistencies-and-recommended-improvements). |
| **Not implemented** | Doesn't exist. Don't assume it. |
| **Recommended (not adopted)** | A suggestion only; not a standard until it is adopted. |

There are **no legacy patterns** yet, because no module code has been written.

---

## 1. Architecture overview

- **Style:** a server-rendered Laravel **web** monolith (MVC + Service layer). **Established:** web routes, Blade, session auth config. **Adopted standard:** a Service layer and Form Requests. **Not an API application:** no `routes/api.php`, no `ApiResponse`, no API Resources.
- **Framework:** Laravel 13 (`laravel/framework` ^13.17, 13.45.0 locked), PHP ^8.3 (8.4 locally). It uses the slim Laravel 11+ skeleton: no `Http/Kernel.php` or `Console/Kernel.php`. Routing, middleware and exceptions are configured in [`bootstrap/app.php`](../bootstrap/app.php).
- **Database:** PostgreSQL is the target (`.env.example`). Tests use in-memory SQLite (`phpunit.xml`).
- **Frontend:** Blade + Vite 8 + Tailwind CSS 4. Vue.js is the intended addition but **not installed**.

### Layers and responsibilities

| Layer | Responsibility | Status |
|---|---|---|
| Routes (`routes/web.php`) | Map URLs to controllers, apply middleware groups | Established (one closure route) |
| Middleware | Session, cookies, CSRF (framework `web` group); `auth` for protected routes | `web` group established; `auth` usage adopted standard |
| Form Requests | Validation + `authorize()` | Adopted standard |
| Controllers | Thin: receive the request, call a service, return a view or redirect | Adopted standard (only the empty base `Controller` exists) |
| Services | Business logic and database work | Adopted standard |
| Models (Eloquent) | Data, casts, relationships | Established (`User`) |
| Policies / Gates | Authorization | Adopted standard, **Not implemented** |
| Blade views | Presentation only | Established (`welcome.blade.php` only, no layout) |

### Request flow — today (Established)

```mermaid
flowchart TD
    A[Browser] --> B["routes/web.php: GET /"]
    B --> C["web middleware group<br/>(session, cookies, CSRF)"]
    C --> D[Route closure]
    D --> E["resources/views/welcome.blade.php"]
```

### Request flow — for new modules (Adopted standard)

```mermaid
flowchart TD
    A[Browser] --> B[routes/web.php]
    B --> C["Middleware: web + auth"]
    C --> D["Form Request<br/>authorize() + rules()"]
    D -->|valid| E[Controller]
    D -->|invalid| R1["Redirect back<br/>with errors + old input"]
    E --> F[Service]
    F --> G[Eloquent Model]
    G --> H[(PostgreSQL)]
    E --> I["Blade View (GET)<br/>or Redirect + flash (POST/PUT/DELETE)"]
```

**How modules interact:** a module reaches another module's data through **Eloquent relationships** (for example `$project->tasks()`). When it needs another module's *business logic*, it calls that module's **Service** (see [§12](#12-application-layer-communication)). There are no events, jobs, or shared repositories (**Not implemented**).

**Shared components (Established):**
- the base `App\Http\Controllers\Controller` (empty, abstract);
- `App\Providers\AppServiceProvider` (empty);
- `App\Models\User`.

No traits, helpers, Blade components or layouts exist yet.

---

## 2. Project directory structure

What exists today (relevant parts only):

```
app/
├── Http/Controllers/Controller.php      # base controller (shared)
├── Models/User.php                      # the only model
└── Providers/AppServiceProvider.php     # empty; register Gates here (see §9)
bootstrap/app.php                        # routing, middleware, exception config
bootstrap/providers.php                  # provider list
config/                                  # stock config (auth: web session guard)
database/
├── factories/UserFactory.php
├── migrations/0001_01_01_00000{0,1,2}_*.php   # users/sessions, cache, jobs
└── seeders/DatabaseSeeder.php
resources/
├── css/app.css                          # Tailwind 4 entry
├── js/app.js                            # empty entry
└── views/welcome.blade.php
routes/web.php, routes/console.php
tests/Feature, tests/Unit                # PHPUnit 12 example tests
docs/FEATURE.md, docs/ARCHITECTURE.md
```

**Where new files go (Adopted standard):**

| File type | Location | Naming | Shared or per feature |
|---|---|---|---|
| Controller | `app/Http/Controllers/` | `{Entity}Controller` | One per resource |
| Service | `app/Services/` | `{Entity}Service` | One per entity |
| Form Requests | `app/Http/Requests/{Entity}/` | `Store{Entity}Request`, `Update{Entity}Request` | Per feature folder |
| Model | `app/Models/` | Singular PascalCase | Shared by all modules |
| Enum | `app/Enums/` | `{Entity}{Attribute}`, e.g. `TaskStatus` | Shared |
| Policy | `app/Policies/` | `{Entity}Policy` | One per model |
| Views | `resources/views/{entities}/` | `index`, `create`, `show`, `edit` | Per feature folder |
| Migration | `database/migrations/` | `{timestamp}_create_{entities}_table` | — |
| Factory | `database/factories/` | `{Entity}Factory` | — |
| Tests | `tests/Feature/{Area}/`, `tests/Unit/{Area}/` | `{Thing}Test` | — |
| Task reports | `docs/{task-name}/` | `YYYY-MM-DD-{type}-{slug}.md` | — |

**Creating directories:** create `app/Services`, `app/Enums`, `app/Policies`, `app/Http/Requests/{Entity}` and `resources/views/{entities}` only when the first file that needs them is added. Don't create empty structure ahead of time. Don't add new top-level directories (`app/Repositories`, `app/Actions`, `app/DTOs`, `Modules/`): they aren't part of this architecture.

---

## 3. Module architecture

A "module" is one entity together with its controller, service, requests, model, enum(s), views, routes, migration and policy. There is no separate module package or folder (**Not implemented**, and not planned).

Representative tree for a parent-child module, `Task` under `Project` (**Adopted standard**):

```
app/Http/Controllers/TaskController.php
app/Http/Requests/Task/StoreTaskRequest.php
app/Http/Requests/Task/UpdateTaskRequest.php
app/Services/TaskService.php
app/Models/Task.php
app/Enums/TaskStatus.php
app/Policies/TaskPolicy.php                       # when authorization is needed
resources/views/tasks/{index,create,show,edit}.blade.php
database/migrations/{timestamp}_create_tasks_table.php
database/factories/TaskFactory.php
routes/web.php                                    # Route::resource('projects.tasks', ...)
tests/Feature/Task/..., tests/Unit/Task/...
```

| Module type | Differences |
|---|---|
| **Standalone** | No parent parameter in controller methods; `Route::resource('{entities}', …)`; the service uses `paginate()` instead of `paginateFor{Parent}()`. |
| **Parent-child** | Dot-notation nested resource (`projects.tasks`), with the parent first in method parameters. **Scope the child to the parent** (`->scoped()`, or an ownership check) so a child can't be reached through another parent's URL. |
| **Shared functionality** | Reuse through relationships, or by calling the owning module's service. Never copy logic between modules. |
| **Authorization / role-based** | Add a Policy (per model) or a Gate (cross-cutting ability), enforced in Form Request `authorize()` or `can:` middleware, and reflected in Blade with `@can`. See [§9](#9-authentication-and-authorization). |

Implement only the CRUD methods and views the feature needs. Not every module needs all seven actions.

---

## 4. Controller standards (Adopted standard)

**Real example (Established):** the base controller, the only controller in the project:

```php
abstract class Controller
{
    //
}
```

Rules for new controllers (the full template is in `.claude/agents/coding-agent.md`):
- **Thin.** Receive the request, call the service, return a `View` or `RedirectResponse`.
- **Constructor injection:** `public function __construct(private readonly {Entity}Service $entityService) {}`.
- **Method order:** `index → create → store → show → edit → update → destroy`. Return types on every method. No comments or docblocks.
- **Input:** Store and Update Form Requests; pass `$request->validated()` only.
- **Responses:** views with `compact(...)`; after writes, `redirect()->route('{parents}.{entities}.index', $parent)->with('success', '{Entity} Created Successfully' / 'Updated' / 'Deleted')`.
- **Authorization:** in the Form Request's `authorize()`, through a Policy or `can:` middleware, or with `$this->authorize()`-style checks where the project adopts them. Never only in Blade.
- **Forbidden:** business logic, database queries, `JsonResponse` / `ApiResponse` / API Resources for web flows, validation code, comments.

```php
public function store(StoreTaskRequest $request, Project $project): RedirectResponse
{
    $this->taskService->create($project, $request->validated());

    return redirect()
        ->route('projects.tasks.index', $project)
        ->with('success', 'Task Created Successfully');
}
```

---

## 5. Service standards (Adopted standard)

**No service exists yet.** Rules:
- **Ownership:** a service owns its module's business logic and database work. It never renders views or redirects.
- **Method names:** `paginateFor{Parent}()` or `paginate()`, `find()`, `create()`, `update()`, `delete()`. Typed parameters and return types; `@param array<string, mixed> $data` docblocks are allowed.
- **Pagination:** return a `LengthAwarePaginator`. The default page size is `public const PER_PAGE = 5`.
- **Eager loading:** use `with()` / `load()` **only for relationships that exist and the view uses**.
- **Ownership fields:** set `user_id` from `Auth::id()` and the parent foreign key from the bound parent model, never from request input.
- **Transactions:** **Not implemented.** Wrap multi-write operations in `DB::transaction()`. Single writes don't need one. *(Recommended, not adopted.)*
- **Other services:** inject them through the constructor only when one module truly needs another's business logic. No circular dependencies.

```php
public function create(Project $project, array $data, ?int $userId = null): Task
{
    $data['user_id'] = $userId ?? Auth::id();
    $data['project_id'] = $project->id;

    return Task::create($data)->load('creator');
}
```

---

## 6. Model and relationship standards

**Real example (Established):** [`app/Models/User.php`](../app/Models/User.php):

```php
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

- **Mass assignment (Variation):** `User` uses the `#[Fillable]` / `#[Hidden]` attributes. The coding-agent template uses `protected $fillable = [...]`. **Both are accepted.** Never use `$guarded = []`.
- **Casts (Established):** use the `casts(): array` method, not the `$casts` property. Passwords use the `hashed` cast.
- **Enum casts (Adopted standard):** `'status' => TaskStatus::class` inside `casts()`.
- **Relationships (Adopted standard):** typed return values (`BelongsTo`, `HasMany`, `BelongsToMany`).
  - **Parent:** `public function project(): BelongsTo`.
  - **Ownership:** `public function creator(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }`.
  - Add only the relationships that are needed. Don't assume every entity has a creator or a parent.
- **Relationships today:** `User` defines **none** (**Not implemented**).
- **Model responsibilities:** attributes, casts, relationships, and small scopes or accessors. No business workflows, and no default `$with`.

---

## 7. Form Request and validation standards (Adopted standard)

**No Form Request exists yet.**
- **Naming:** `app/Http/Requests/{Entity}/Store{Entity}Request.php` and `Update{Entity}Request.php`.
- **Validation:** the `rules()` method returns arrays of rules. Update requests use `sometimes` for optional fields.
- **Lengths:** `max:` matches the column length (for example `string('title', 200)` → `max:200`).
- **Enums:** `Rule::enum({Entity}Status::class)`, with the enum class imported.
- **Foreign keys** coming from input: `exists:` / `Rule::exists(...)`, scoped to what the user may access.
- **Authorization:** `authorize()` returns a Policy or Gate result. The template's `return true` is acceptable **only** for actions with no ownership or role rule (see Inconsistency in §16).
- **Where validation must not live:** controllers, services, Blade, or JavaScript as the only check.

```php
public function rules(): array
{
    return [
        'title' => ['required', 'string', 'max:200'],
        'description' => ['required', 'string'],
        'status' => ['required', Rule::enum(TaskStatus::class)],
    ];
}
```

---

## 8. Blade and frontend standards

**Established today:**
- One view, [`resources/views/welcome.blade.php`](../resources/views/welcome.blade.php). It is a standalone HTML page with **no layout** and no components.
- It loads assets with `@vite(['resources/css/app.css', 'resources/js/app.js'])`, but only when `public/build/manifest.json` or `public/hot` exists. Otherwise it falls back to inline Tailwind CSS.
- [`resources/css/app.css`](../resources/css/app.css) is the Tailwind 4 entry (`@import 'tailwindcss'`), with `@source` paths and the `Instrument Sans` font set in `@theme`.
- [`resources/js/app.js`](../resources/js/app.js) is empty.
- [`vite.config.js`](../vite.config.js) uses `laravel-vite-plugin` with `refresh: true`, `@tailwindcss/vite`, and Bunny Fonts.

**Adopted standard for new modules:**
- **Directories:** `resources/views/{entities}/{index,create,show,edit}.blade.php`.
- **Layout:** **Not implemented.** The first module must add one shared layout, and every page uses it afterwards. Breeze provides `layouts/app.blade.php` and Blade components when installed. Don't create a second layout.
- **Forms:** `@csrf` on every form; `@method('PUT'|'PATCH')` for updates, `@method('DELETE')` for deletes. Use `old()` for repopulation.
- **Flash messages:** the `success` session key, shown from the layout: `@if (session('success')) … @endif`.
- **Validation errors:** `$errors` / `@error('field')`.
- **Output:** escape with `{{ }}`. Use `{!! !!}` only for trusted HTML. No queries or business logic in Blade.
- **JS and CSS:** go through the Vite entry points. Don't add another CSS framework. When Vue is installed, mount components from `resources/js/app.js` inside Blade pages (no Inertia, no Vue Router).
- **Frontend → backend:** normal form posts and links. JSON endpoints only for explicit AJAX needs.

---

## 9. Authentication and authorization

**Authentication — today (Established):**
- [`config/auth.php`](../config/auth.php) defines one `web` guard (`session` driver) with the Eloquent `users` provider (`App\Models\User`), and the `users` password broker (`password_reset_tokens` table).
- **There are no login, registration or password-reset routes, controllers or views.**

**Authentication — standard:**
- **Laravel Breeze** is the authentication foundation. It is **not installed yet** (`laravel/breeze` is not in `composer.json`), and installing it needs the owner's approval.
- Follow Breeze's implementation and use the `web` guard. Never build a parallel auth system or a custom login.
- Until Breeze is installed, `auth`-protected routes can't redirect guests: there is no `login` route. Report that as a blocker.

**Authorization — today:** **Not implemented.** There are no Policies, no Gates, no `can:` middleware, and no roles or permissions columns or tables (`users` has only `name`, `email`, `email_verified_at`, `password`, `remember_token`).

**Authorization — standard (Adopted):**
- **Use native Laravel Gates and Policies only. No external permission packages.**
- **Gates:** define them in `App\Providers\AppServiceProvider::boot()` with `Gate::define(...)`, for cross-cutting abilities such as "access admin panel".
- **Policies:** `app/Policies/{Entity}Policy.php`, for per-model actions (`view`, `update`, `delete`), discovered automatically by naming convention.
- **How roles are stored:** **decided 2026-12-08, not implemented yet.** A `role` column on `users` backed by a `UserRole` enum (`admin`, `employee`), with fixed native Gates/Policies per role. No per-employee permissions table. See [`docs/plan/SRS.md`](plan/SRS.md) §2.4 (permissions matrix) and decision D-11; built in Phase 0 ([`docs/plan/ROADMAP.md`](plan/ROADMAP.md)).
- **Enforcement:**
  - **Routes:** `->middleware('can:update,task')`, or route groups.
  - **Controllers:** Form Request `authorize()` returning `$this->user()->can('update', $this->route('task'))`.
  - **Blade:** `@can` / `@cannot`, for display only.

  The server always enforces. Hiding a button is not authorization.
- **Authentication vs authorization:**
  - **Authentication** checks *who* the user is: the `auth` middleware and the `web` guard.
  - **Authorization** checks *what* they may do: Gates, Policies and `can`.

---

## 10. Database and migration standards

**Established migrations:**

| Migration | Tables |
|---|---|
| `0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens`, `sessions` |
| `0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` |
| `0001_01_01_000002_create_jobs_table.php` | `jobs`, `job_batches`, `failed_jobs` |

**Conventions:**
- **Tables (Established):** plural `snake_case` (`users`, `job_batches`).
- **Columns (Established):** `snake_case`, timestamps as `*_at`, foreign keys as `{model}_id`.
- **Column order (Adopted):** `id()` → own columns → foreign keys → `timestamps()`.
- **Foreign keys (Adopted):** `foreignId('{parent}_id')->constrained()->cascadeOnDelete()`, or another delete behavior when the domain needs it.
  - **Inconsistency:** the stock `sessions.user_id` is `foreignId()->nullable()->index()` with **no constraint**. That is framework behavior; don't copy it for domain tables.
- **Pivot tables (Adopted):**
  - alphabetical singular names (`category_task`);
  - no `id()`;
  - two `foreignId` columns;
  - `$table->primary([...])`;
  - timestamps only when they're needed.
- **Indexes (Established):** `unique()` on lookup identity columns (`users.email`), and `index()` on filter or sort columns (`jobs.queue`, `sessions.last_activity`). Add indexes for the foreign keys and filters the module queries.
- **Enum columns (Adopted):** `$table->enum('status', ['pending', 'in_progress', 'done'])->default('pending')`, with **literal values** and no PHP enum import.
- **Never edit an existing migration;** add a new one. Never run destructive migrations without approval.
- **Transactions:** see [§5](#5-service-standards-adopted-standard).

---

## 11. Enum standards (Adopted standard)

**No enum exists yet** (no `app/Enums`).

```php
namespace App\Enums;

enum TaskStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Done = 'done';
}
```

- **Location and naming:** `app/Enums/{Entity}{Attribute}.php`. Cases in PascalCase, values in `snake_case` strings.
- **Type:** string-backed only, used for fixed value sets. Don't use enums for free-form strings.
- **Model cast:** `'status' => TaskStatus::class` in `casts()`.
- **Validation:** `Rule::enum(TaskStatus::class)`.
- **Comparison:** `$task->status === TaskStatus::Done`, **never** `=== 'done'`.
- **Migrations** list the literal values (`['pending', 'in_progress', 'done']`) and **must not import the PHP enum**, so old migrations keep working if the enum changes later.

---

## 12. Application layer communication

| From → To | Allowed | Discouraged or forbidden |
|---|---|---|
| Route → Controller | Resource routes inside middleware groups | Closures for module logic (the stock `/` closure is fine) |
| Controller → Form Request | Type-hinted injection | Manual `$request->validate()`, `$request->all()` |
| Controller → Service | Constructor-injected service | Queries or business rules in the controller |
| Service → Model | Eloquent and relationships | Raw SQL with user input; HTTP or view logic |
| Service → Service | Constructor injection, when the logic truly belongs to the other module | Circular dependencies; calls inside loops |
| Model → Database | Eloquent | Business workflows in models |
| Controller → Blade | `view()` with prepared data | Queries, lazy-loaded relationships in loops, or business logic in Blade |

To avoid duplicate queries:
- load what the view needs once, in the service (`with`, `withCount`);
- don't re-fetch a route-bound model;
- don't call the same service method twice in one request.

Add no repositories, DTOs, interfaces or action classes unless the project adopts them (**Not implemented**).

---

## 13. Error handling and responses

**Established:**
- [`bootstrap/app.php`](../bootstrap/app.php) renders exceptions as JSON when the request path is `api/*` or the request expects JSON; otherwise it uses the default HTML error pages.
- Logging uses the `stack` channel with `single` (`storage/logs/laravel.log`) by default (`config/logging.php`, `.env.example`).
- There are no custom exception classes or error views.

**Adopted standard:**

| Case | Behavior |
|---|---|
| Validation failure | The Form Request redirects back with `$errors` and old input (HTTP 302) |
| Authorization failure | `AuthorizationException` → 403 |
| Not found | Route-model binding → 404. Scoped nested bindings → 404 for a child under the wrong parent |
| Unauthenticated | `auth` middleware → redirect to `login` (needs Breeze) |
| Success after a write | Redirect + `->with('success', '{Entity} {Action} Successfully')` |
| Unexpected error | Let it reach the handler; don't swallow it. Use `report()` or `Log::error()` only with context and **no secrets or personal data** |

---

## 14. Performance and scalability conventions

- **Eager loading and N+1:** load only the relationships that are used, in the service (`with`, `load`, `withCount`). Never trigger lazy loading in Blade loops.
- **Pagination:** list endpoints paginate (`PER_PAGE = 5` by default). No unbounded `->get()` on growing tables.
- **Queries:** index the foreign keys and filter columns; select only what's needed for heavy lists; avoid duplicate queries ([§12](#12-application-layer-communication)).
- **Database connections:** one default connection (`pgsql` target). There is no read replica or pooler (**Not implemented**).
- **Assets:** a single Vite bundle per entry (`app.css`, `app.js`). Don't add per-page CDN scripts. Production builds use `npm run build`.
- **Caching:** the `database` cache store is configured (`CACHE_STORE=database`), but **no application caching is used** (**Not implemented**). Add it only for measured hot paths.
- **Queues:** the `database` queue is configured, but **no jobs exist** (**Not implemented**).
- **Load target:** 200 RPS per affected endpoint, measured by `performance-tester` (see `CLAUDE.md`).

---

## 15. Example of a correctly implemented module

There is **no real module in the code yet**. The reference implementation is the set of coding-agent templates (`Task` under `Project`) in [`.claude/agents/coding-agent.md`](../.claude/agents/coding-agent.md): controller, service, Store and Update requests, enum, migration, routes and model. Once the first real module is merged, replace this section with links to its files.

---

## 16. Known inconsistencies and recommended improvements

**Inconsistencies (verified):**
1. **Mass assignment styles differ:** `User` uses `#[Fillable]`, the template uses `$fillable`. Both are accepted (§6).
2. **Template `authorize()` returns `true`.** That conflicts with the Gate and Policy standard for owned or role-based records. Use a real check whenever ownership or roles apply.
3. **The nested route template has no `->scoped()`.** Without scoping or an ownership check, child records can be reached through another parent's URL.
4. **Tests run on SQLite while the target is PostgreSQL.** Database-specific behavior (enum `CHECK` constraints, JSON operators, case sensitivity) isn't covered by tests.
5. **`composer test` calls `php artisan test`**, which stalled on this machine; `CLAUDE.md` says to use `vendor/bin/phpunit`.
6. **The feature map path:** some specs refer to `docs/FEATURES.md`; the real file is `docs/FEATURE.md`.
7. **No layout exists:** `welcome.blade.php` is standalone, with inline fallback CSS.
8. **`sessions.user_id` has no foreign key constraint** (framework default).
9. **`AGENTS.md` still holds the Laravel Boost bootstrap instructions** (Boost isn't installed).

**Recommended (not adopted):**
- `DB::transaction()` for multi-write service methods.
- A decision on how roles are stored, before the first role-based module.
- A Postgres-backed CI test run.

**Waiting for the owner's approval:**
- Installing Laravel Breeze.
- Installing Vue.js.
