# Architecture — Space Management System

> Written on 2026-12-08 from the code at commit `e011315` plus uncommitted docs and config. Status statements updated on 2026-12-08 after Phase 0 Foundation ([report](foundation/2026-12-08-feature-phase-0-foundation.md)). This is the main architecture reference for new modules. Feature inventory: [`docs/FEATURE.md`](FEATURE.md).

## How to read this document

The project has its first module (**Staff**, Phase 0) on top of the Laravel 13 scaffold and Breeze; no space or membership business module exists yet. Every rule below carries one of these labels:

| Label | Meaning |
|---|---|
| **Established** | Exists in the code today and is used consistently. Copy it. |
| **Adopted standard** | Decided by the project owner (templates in [`.claude/agents/coding-agent.md`](../.claude/agents/coding-agent.md), rules in [`CLAUDE.md`](../CLAUDE.md)) but **not yet in the code**. New modules must follow it; the first module will make it real. |
| **Variation** | Two accepted ways to do the same thing. |
| **Inconsistency** | A known mismatch to keep in mind. See [§16](#16-known-inconsistencies-and-recommended-improvements). |
| **Not implemented** | Doesn't exist. Don't assume it. |
| **Recommended (not adopted)** | A suggestion only; not a standard until it is adopted. |

There are **no legacy patterns** yet. The Staff module is the first real example of the standards (see [§15](#15-example-of-a-correctly-implemented-module)).

---

## 1. Architecture overview

- **Style:** a server-rendered Laravel **web** monolith (MVC + Service layer). **Established:** web routes, Blade, Breeze session auth, a Service layer and Form Requests (Staff module). **Not an API application:** no `routes/api.php`, no `ApiResponse`, no API Resources.
- **Framework:** Laravel 13 (`laravel/framework` ^13.17, 13.45.0 locked), PHP ^8.3 (8.4 locally). It uses the slim Laravel 11+ skeleton: no `Http/Kernel.php` or `Console/Kernel.php`. Routing, middleware and exceptions are configured in [`bootstrap/app.php`](../bootstrap/app.php).
- **Database:** PostgreSQL is the target (`.env.example`). Tests use in-memory SQLite (`phpunit.xml`).
- **Frontend:** Blade + Vite 8 + Tailwind CSS 4 + Alpine.js (from Breeze). Vue.js is **not installed** (decision D-14: Breeze Blade without Vue).

### Layers and responsibilities

| Layer | Responsibility | Status |
|---|---|---|
| Routes (`routes/web.php`, `routes/auth.php`) | Map URLs to controllers, apply middleware groups | Established |
| Middleware | Session, cookies, CSRF (framework `web` group) + `EnsureUserIsActive`; `auth` and `can:` for protected routes | Established |
| Form Requests | Validation + `authorize()` | Established (`app/Http/Requests/Staff/*`) |
| Controllers | Thin: receive the request, call a service, return a view or redirect | Established (`StaffController`) |
| Services | Business logic and database work | Established (`StaffService`) |
| Models (Eloquent) | Data, casts, relationships | Established (`User`) |
| Policies / Gates | Authorization | Gates established (`AppServiceProvider`); Policies **Not implemented** |
| Blade views | Presentation only | Established (Breeze layout and components, `staff/*`) |

### Request flow — for modules (Established by the Staff module)

```mermaid
flowchart TD
    A[Browser] --> B[routes/web.php]
    B --> C["Middleware: web (+ EnsureUserIsActive) + auth + can:"]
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
- `App\Providers\AppServiceProvider` (the Gates);
- `App\Models\User` and `App\Enums\UserRole`;
- `App\Http\Middleware\EnsureUserIsActive` (in the `web` group);
- the Breeze layouts (`resources/views/layouts/`) and Blade components (`resources/views/components/`).

No traits or helpers exist yet.

---

## 2. Project directory structure

What exists today (relevant parts only):

```
app/
├── Enums/UserRole.php
├── Http/Controllers/Controller.php      # base controller (shared)
├── Http/Controllers/Auth/*, ProfileController.php   # Breeze
├── Http/Controllers/StaffController.php, SubscriberController.php, PlanController.php
├── Http/Middleware/EnsureUserIsActive.php
├── Http/Requests/Auth/LoginRequest.php, ProfileUpdateRequest.php, Staff/*, Subscriber/*, Plan/*
├── Models/User.php, Subscriber.php, Plan.php
├── Providers/AppServiceProvider.php     # Gates (see §9)
├── Services/StaffService.php, SubscriberService.php, PlanService.php
└── View/Components/{AppLayout,GuestLayout}.php
bootstrap/app.php                        # routing, middleware, exception config
bootstrap/providers.php                  # provider list
config/                                  # stock config (auth: web session guard)
database/
├── factories/UserFactory.php, SubscriberFactory.php, PlanFactory.php
├── migrations/0001_01_01_00000{0,1,2}_*.php   # users/sessions, cache, jobs
├── migrations/2026_12_08_000000_add_role_and_is_active_to_users_table.php
├── migrations/2026_12_08_000001_create_subscribers_table.php
├── migrations/2026_12_08_000002_create_plans_table.php
└── seeders/DatabaseSeeder.php, AdminSeeder.php
resources/
├── css/app.css                          # Tailwind 4 entry
├── js/app.js                            # starts Alpine.js
└── views/dashboard.blade.php, auth/, components/, layouts/, profile/, staff/, subscribers/, plans/
routes/web.php, routes/auth.php, routes/console.php
tests/Feature, tests/Unit                # PHPUnit 12
├── Feature/Subscriber/, Feature/Database/SubscribersTableTest.php
└── Unit/Subscriber/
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

## 4. Controller standards (Established)

**Real example:** [`app/Http/Controllers/StaffController.php`](../app/Http/Controllers/StaffController.php), extending the empty abstract base `App\Http\Controllers\Controller`. The Breeze controllers in `app/Http/Controllers/Auth/` keep Breeze's own shape.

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

## 5. Service standards (Established)

**Real examples:** [`app/Services/StaffService.php`](../app/Services/StaffService.php) (`paginate()`, `create()`, `deactivate()`) and [`app/Services/SubscriberService.php`](../app/Services/SubscriberService.php) (`paginate(array $filters)` with search and status filters and `withQueryString()`, `create()`, `update()`, `activate()`, `deactivate()`). Flags such as `is_active` are set explicitly in the service, never mass-assigned from input. User text in `LIKE` patterns is escaped (`escape '!'`). Rules:
- **Ownership:** a service owns its module's business logic and database work. It never renders views or redirects.
- **Method names:** `paginateFor{Parent}()` or `paginate()`, `find()`, `create()`, `update()`, `delete()`. Typed parameters and return types; `@param array<string, mixed> $data` docblocks are allowed.
- **Pagination:** return a `LengthAwarePaginator`. The default page size is `public const PER_PAGE = 30`.
- **Eager loading:** use `with()` / `load()` **only for relationships that exist and the view uses**.
- **Ownership fields:** set `user_id` from `Auth::id()` and the parent foreign key from the bound parent model, never from request input.
- **Transactions:** **Established (Phases 3–5).** Multi-write and check-then-write service methods run in `DB::transaction()` and lock the row they check with `lockForUpdate()`. Lock order is always subscriber, then subscription (`SubscriptionService::create()`, `RenewalService::renew()`, `PaymentService::void()`); payment, freeze, unfreeze and cancel lock one subscription row. Status changes go through `SubscriptionService::transition()`, a conditional `UPDATE … WHERE status IN (…)`. `lockForUpdate()` is a no-op on SQLite, so the race guards are unverified until a PostgreSQL run. Single writes don't need a transaction.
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
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }
}
```

- **Mass assignment (Variation):** `User` uses the `#[Fillable]` / `#[Hidden]` attributes. [`app/Models/Subscriber.php`](../app/Models/Subscriber.php) uses `protected $fillable = [...]` (without `is_active`), like the coding-agent template. **Both are accepted.** Never use `$guarded = []`.
- **Small static helpers (Established, `Subscriber::normalizePhone()`):** a pure value helper used by the Form Requests and the service may live on the model.
- **Casts (Established):** use the `casts(): array` method, not the `$casts` property. Passwords use the `hashed` cast.
- **Enum casts (Established):** `'role' => UserRole::class` inside `casts()` (`User`); new modules follow the same form (`'status' => TaskStatus::class`).
- **Relationships (Adopted standard):** typed return values (`BelongsTo`, `HasMany`, `BelongsToMany`).
  - **Parent:** `public function project(): BelongsTo`.
  - **Ownership:** `public function creator(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }`.
  - Add only the relationships that are needed. Don't assume every entity has a creator or a parent.
- **Relationships today:** `User`, `Subscriber` and `Plan` define **none** (**Not implemented**).
- **Model responsibilities:** attributes, casts, relationships, and small scopes or accessors. No business workflows, and no default `$with`.
- **Soft deletes (Established, 2026-12-09, D-38…D-41):** `User`, `Plan`, `Subscriber`, `Subscription`, `Payment` and `SubscriptionFreeze` use `SoftDeletes`. Users, plans and subscribers also get a `deleted_by` (FK to `users`), set by the service in the same transaction as the delete and cleared on restore; it is stored only (no relation, not shown). Subscriptions, payments and freezes are soft deleted **only** together with their subscriber (`SubscriberService::delete()` / `restore()`), so the default scope hides a deleted subscriber's records from every query that goes through Eloquent (including `toBase()` aggregates) and route binding returns 404. Relations that name a user or a plan on kept records use `->withTrashed()` (`Payment::recorder()` / `voider()`, `SubscriptionFreeze::performer()` / `unfrozenBy()`, `Subscription::plan()`), so a deleted employee's or plan's name stays on the history. Uniqueness checks that the database enforces across deleted rows (`Plan::nameTaken()`, payment `form_token` lookups, seeder guards) use `withTrashed()`; Form Request `unique` rules use `->withoutTrashed()` plus a closure that names the deleted owner ("… Restore it instead."). Restore routes use `->withTrashed()` and the controller does `abort_unless($model->trashed(), 404)`.

---

## 7. Form Request and validation standards (Established)

**Real examples:** [`app/Http/Requests/Staff/StoreStaffRequest.php`](../app/Http/Requests/Staff/StoreStaffRequest.php) and [`DeactivateStaffRequest.php`](../app/Http/Requests/Staff/DeactivateStaffRequest.php); both re-check the `manage-staff` Gate in `authorize()`. [`app/Http/Requests/Subscriber/`](../app/Http/Requests/Subscriber/) adds:
- **Input normalization** in `prepareForValidation()` (`StoreSubscriberRequest` / `UpdateSubscriberRequest` normalize `phone` before the rules run).
- **Unique on update:** `Rule::unique('subscribers', 'phone')->ignore($this->route('subscriber'))`.
- **Query-string filters:** `IndexSubscriberRequest` validates `search` / `status` and sets `$redirectRoute = 'subscribers.index'` so an invalid filter doesn't redirect back to itself.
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
- **Layout:** Breeze [`resources/views/layouts/app.blade.php`](../resources/views/layouts/app.blade.php) (`<x-app-layout>`) is the single app layout, with `layouts/navigation.blade.php`; guest pages use `layouts/guest.blade.php`. Both load fonts with `@fonts` (self-hosted Instrument Sans). Breeze Blade components live in `resources/views/components/`.
- **Visual system (2026-12-08):** theme colors `pine`, `pine-soft`, `sage`, `tape`, `paper` and `rule` (`@theme` in `resources/css/app.css`) and the `ui-*` component classes: `ui-label`, `ui-input`, `ui-textarea`, `ui-select`, `ui-button`, `ui-button-quiet`, `ui-button-danger`, `ui-link`, `ui-panel` (white surface, thin rule, no shadow) and `ui-desk` / `ui-desk-on` (active/inactive marker). The app layout (pine top bar, tape underline on the active link, headings on the paper background) and the auth and Subscribers pages use them. **New pages use the `ui-*` classes**, not the older Breeze components (`x-text-input`, `x-primary-button`…), which Staff, Profile and Dashboard still use until they're restyled. Wrap wide tables in `relative overflow-x-auto`: without `relative`, the `sr-only` labels inside escape the scroll area and widen the page on mobile.
- There is no public landing page: `/` redirects to `/login` (`routes/web.php`). The stock `welcome.blade.php` was deleted on 2026-12-08.
- [`resources/css/app.css`](../resources/css/app.css) is the Tailwind 4 entry (`@import 'tailwindcss'`, `@plugin '@tailwindcss/forms'`), with `@source` paths (incl. `../views`) and the `Instrument Sans` font set in `@theme`. There is no `tailwind.config.js` or `postcss.config.js`.
- [`resources/js/app.js`](../resources/js/app.js) starts Alpine.js.
- [`vite.config.js`](../vite.config.js) uses `laravel-vite-plugin` with `refresh: true`, `@tailwindcss/vite`, and Bunny Fonts.
- **Real example:** `resources/views/staff/{index,create}.blade.php`.

**Adopted standard for new modules:**
- **Directories:** `resources/views/{entities}/{index,create,show,edit}.blade.php`.
- **Layout (Established):** every app page uses `<x-app-layout>` (Breeze `layouts/app.blade.php`). Don't create a second layout.
- **Forms:** `@csrf` on every form; `@method('PUT'|'PATCH')` for updates, `@method('DELETE')` for deletes. Use `old()` for repopulation.
- **Flash messages (Established):** the `success` session key, shown from the layout with `role="status"`.
- **Validation errors (Established):** Breeze's per-field `<x-input-error :messages="$errors->get('field')" />`.
- **Output:** escape with `{{ }}`. Use `{!! !!}` only for trusted HTML. No queries or business logic in Blade.
- **Arabic and English (Established, 2026-12-08):** Arabic is the default and is shown right-to-left (`<html dir>` in both layouts, set from `app()->getLocale()`); see FEATURE.md C.10.
  - Every visible string goes through `__()` / `trans_choice()` with the English text as the key, and gets an entry in `lang/ar.json` (Arabic plurals need 6 forms: 0 | 1 | 2 | 3–10 | 11–99 | 100+). New validation fields get an Arabic name in `lang/ar/validation.php` `attributes`.
  - Flash messages stay English keys in controllers; the layout translates them where they are shown.
  - Use logical Tailwind classes only (`ms-`/`me-`, `ps-`/`pe-`, `start-`/`end-`, `text-start`, `border-s`), never `ml-`/`mr-`/`left-`/`right-`/`text-left`.
  - Keep phone numbers, prices and other Latin-digit values left-to-right with an inner `<span dir="ltr">` (on the cell or block itself it would left-align it), and `dir="ltr"` on email, phone and number inputs.
- **JS and CSS:** go through the Vite entry points. Don't add another CSS framework. When Vue is installed, mount components from `resources/js/app.js` inside Blade pages (no Inertia, no Vue Router).
- **Frontend → backend:** normal form posts and links. JSON endpoints only for explicit AJAX needs.

---

## 9. Authentication and authorization

**Authentication — today (Established):**
- [`config/auth.php`](../config/auth.php) defines one `web` guard (`session` driver) with the Eloquent `users` provider (`App\Models\User`), and the `users` password broker (`password_reset_tokens` table).
- **Laravel Breeze** (`^2.4`, Blade stack) is installed (owner-approved 2026-12-08): login, logout, password reset, email verification, password confirm/update and profile (`routes/auth.php`, `app/Http/Controllers/Auth/*`). **Registration is closed** (no register routes) and profile self-delete was removed.
- **Inactive users:** `LoginRequest::authenticate()` attempts with `is_active => true` (generic `auth.failed` error). `App\Http\Middleware\EnsureUserIsActive`, appended to the `web` group in `bootstrap/app.php`, logs out a signed-in user whose `is_active` is false and redirects to `login`.
- The first Admin is created by `database/seeders/AdminSeeder.php` from the `ADMIN_*` values (`config('auth.seed_admin')`).

**Authentication — standard:**
- Follow Breeze's implementation and use the `web` guard. Never build a parallel auth system or a custom login.

**Authorization — today (Established):** a `role` column on `users` (enum `admin`/`employee`) backed by `App\Enums\UserRole`, plus `is_active`. Six Admin-only Gates in `AppServiceProvider::boot()` (`manage-staff`, `manage-plans`, `toggle-subscriber`, `cancel-subscription`, `void-payment`, `view-payment-totals`). `cancel-subscription` and `void-payment` follow the same pattern (`can:` route middleware + Form Request `authorize()` re-check + `@can` around the controls). `view-payment-totals` guards the dashboard's money section: `DashboardController` computes the totals only when the Gate passes (otherwise nothing reaches the view), `IndexDashboardRequest` validates `from`/`to` only for Admins, and the view checks again. Every other route (subscribers, subscriptions, payments, freezes, renewal) needs only `auth` (SRS §2.4). Real enforcement: `can:manage-staff` on the staff route group, a Gate re-check in the Staff Form Requests, and `@can('manage-staff')` for the menu link. `toggle-subscriber` is enforced the same way: `can:toggle-subscriber` on the activate / deactivate route group, a re-check in `ToggleSubscriberRequest::authorize()`, and `@can('toggle-subscriber')` around the buttons on `subscribers/show`. The other subscriber routes need only `auth` (both roles). `manage-plans` is enforced the same way: `can:manage-plans` on the plans write route group (create, store, edit, update, activate, deactivate), a re-check in `StorePlanRequest`/`UpdatePlanRequest`/`TogglePlanRequest::authorize()`, and `@can('manage-plans')` around the write controls on `plans/index` and `plans/show`; `plans.index` and `plans.show` need only `auth`. **Delete and restore (2026-12-09)** reuse the existing Gates, no new ones: `staff.destroy` / `staff.restore` under `can:manage-staff` (`DeleteStaffRequest` extends `DeactivateStaffRequest`: an Employee who isn't yourself; `RestoreStaffRequest`; the staff list itself goes through `IndexStaffRequest`), `plans.destroy` / `plans.restore` under `can:manage-plans` (`TogglePlanRequest`), `subscribers.destroy` / `subscribers.restore` under `can:toggle-subscriber` (`ToggleSubscriberRequest`). Listing deleted plans or subscribers (`?status=deleted`) is authorized in `IndexPlanRequest` / `IndexSubscriberRequest::authorize()` (403 for an Employee), and the "Deleted" filter option is drawn only inside `@can`. Collecting a payment over the whole balance (`subscribers.payments.collect`) needs only `auth`, like recording one. No Policies yet.

**Authorization — standard (Adopted):**
- **Use native Laravel Gates and Policies only. No external permission packages.**
- **Gates:** define them in `App\Providers\AppServiceProvider::boot()` with `Gate::define(...)`, for cross-cutting abilities such as "access admin panel".
- **Policies:** `app/Policies/{Entity}Policy.php`, for per-model actions (`view`, `update`, `delete`), discovered automatically by naming convention.
- **How roles are stored (Established, Phase 0):** a `role` column on `users` backed by the `UserRole` enum (`admin`, `employee`), with fixed native Gates/Policies per role. No per-employee permissions table. See [`docs/plan/SRS.md`](plan/SRS.md) §2.4 (permissions matrix) and decision D-11.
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
| `2026_12_08_000000_add_role_and_is_active_to_users_table.php` | `users.role` (enum, literal values), `users.is_active` |
| `2026_12_08_000001_create_subscribers_table.php` | `subscribers` (unique `phone`, nullable unique `email`, indexed `is_active`) |
| `2026_12_08_000002_create_plans_table.php` | `plans` (unique `name`, `decimal(10,2)` `price`, `max_freeze_days` default 0, indexed `is_active`) |
| `2026_12_08_000003_add_case_insensitive_unique_name_to_plans_table.php` | `plans`: unique expression index `plans_name_lower_unique` on `lower(name)` (raw SQL; works on PostgreSQL and SQLite) |
| `2026_12_09_000009_add_soft_deletes_to_core_tables.php` | `deleted_at` on `users`, `plans`, `subscribers`, `subscriptions`, `payments`, `subscription_freezes`; `deleted_by` (nullable FK to `users`, restrict) on `users`, `plans`, `subscribers`, added with plain `ALTER TABLE … ADD COLUMN … REFERENCES` so SQLite doesn't rebuild the tables (GOTCHA-007) |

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
- **Enum columns (Established, `users.role`):** `$table->enum('status', ['pending', 'in_progress', 'done'])->default('pending')`, with **literal values** and no PHP enum import.
- **Never edit an existing migration;** add a new one. Never run destructive migrations without approval.
- **Transactions:** see [§5](#5-service-standards-adopted-standard).

---

## 11. Enum standards (Established)

**Real example:** [`app/Enums/UserRole.php`](../app/Enums/UserRole.php) (`Admin = 'admin'`, `Employee = 'employee'`), cast on `User` and compared as `$this->role === UserRole::Admin`. The generic form:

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
| Unauthenticated | `auth` middleware → redirect to `login` (Breeze) |
| Success after a write | Redirect + `->with('success', '{Entity} {Action} Successfully')` |
| Unexpected error | Let it reach the handler; don't swallow it. Use `report()` or `Log::error()` only with context and **no secrets or personal data** |

---

## 14. Performance and scalability conventions

- **Eager loading and N+1:** load only the relationships that are used, in the service (`with`, `load`, `withCount`). Never trigger lazy loading in Blade loops.
- **Pagination:** list endpoints paginate (`PER_PAGE = 30` by default). No unbounded `->get()` on growing tables.
- **Queries:** index the foreign keys and filter columns; select only what's needed for heavy lists; avoid duplicate queries ([§12](#12-application-layer-communication)).
- **Database connections:** one default connection (`pgsql` target). There is no read replica or pooler (**Not implemented**).
- **Assets:** a single Vite bundle per entry (`app.css`, `app.js`). Don't add per-page CDN scripts. Production builds use `npm run build`.
- **Caching:** the `database` cache store is configured (`CACHE_STORE=database`), but **no application caching is used** (**Not implemented**). Add it only for measured hot paths.
- **Queues:** the `database` queue is configured, but **no jobs exist** (**Not implemented**).
- **Load target:** 200 RPS per affected endpoint, measured by `performance-tester` (see `CLAUDE.md`).

---

## 15. Example of a correctly implemented module

The **Staff** module (Phase 0) is the first real, standalone module:
- routes: [`routes/web.php`](../routes/web.php) (`Route::resource('staff', …)->only([...])` plus `staff.deactivate`, inside `['auth', 'can:manage-staff']`);
- controller: [`app/Http/Controllers/StaffController.php`](../app/Http/Controllers/StaffController.php) (thin, constructor-injected service);
- Form Requests: [`app/Http/Requests/Staff/`](../app/Http/Requests/Staff/) (Gate re-check in `authorize()`);
- service: [`app/Services/StaffService.php`](../app/Services/StaffService.php);
- model and enum: `App\Models\User`, [`app/Enums/UserRole.php`](../app/Enums/UserRole.php); migration `2026_12_08_000000_add_role_and_is_active_to_users_table.php`;
- views: `resources/views/staff/{index,create}.blade.php` on `<x-app-layout>`.

The **Subscriber** module (Phase 1) is the full CRUD-plus-search example (no delete):
- routes: `Route::resource('subscribers', …)->except(['destroy'])` inside `auth`, plus `subscribers.activate` / `subscribers.deactivate` inside `['auth', 'can:toggle-subscriber']`;
- controller: [`app/Http/Controllers/SubscriberController.php`](../app/Http/Controllers/SubscriberController.php) (`index → create → store → show → edit → update`, then `activate` / `deactivate`; `show` / `edit` use the route-bound model without re-fetching);
- Form Requests: [`app/Http/Requests/Subscriber/`](../app/Http/Requests/Subscriber/) (`Index`, `Store`, `Update`, `Toggle`);
- service: [`app/Services/SubscriberService.php`](../app/Services/SubscriberService.php); model and factory: `App\Models\Subscriber`, `Database\Factories\SubscriberFactory`; migration `2026_12_08_000001_create_subscribers_table.php`;
- views: `resources/views/subscribers/{index,create,edit,show}.blade.php` (GET search form refilled from the validated filters, paginator `links()`).

The **Payments** module (Phase 4) is the example for money and check-then-write:
- routes: `subscriptions.payments.store` (`auth`) and `payments.void` (`auth`, `can:void-payment`);
- controller: [`app/Http/Controllers/PaymentController.php`](../app/Http/Controllers/PaymentController.php); Form Requests with a per-form error bag (`payment-{id}`, `void-{id}`);
- service: [`app/Services/PaymentService.php`](../app/Services/PaymentService.php): `record()` runs in a transaction with the subscription row locked, a one-time `form_token` (unique index) against double submits, amounts as bcmath strings, and calls `SubscriptionService::markFullyPaid()`; `void()` is one conditional update under the subscriber lock;
- model: `App\Models\Payment` (nothing mass-assignable, `money()` normalizes database sums).

The **Dashboard** (Phase 6) is the example for a read-only aggregate page: [`DashboardController`](../app/Http/Controllers/DashboardController.php) → [`DashboardService`](../app/Services/DashboardService.php) (one grouped count by status, one grouped payment sum by method, one owed-total query) with Admin-only parts behind a Gate checked on the server.

For parent-child modules, also see the coding-agent templates (`Task` under `Project`) in [`.claude/agents/coding-agent.md`](../.claude/agents/coding-agent.md).

---

## 16. Known inconsistencies and recommended improvements

**Inconsistencies (verified):**
1. **Mass assignment styles differ:** `User` uses `#[Fillable]`, the template uses `$fillable`. Both are accepted (§6).
2. **Template `authorize()` returns `true`.** That conflicts with the Gate and Policy standard for owned or role-based records. Use a real check whenever ownership or roles apply.
3. **The nested route template has no `->scoped()`.** Without scoping or an ownership check, child records can be reached through another parent's URL.
4. **Tests run on SQLite while the target is PostgreSQL.** Database-specific behavior (enum `CHECK` constraints, JSON operators, case sensitivity) isn't covered by tests.
5. **`composer test` calls `php artisan test`**, which stalled on this machine; `CLAUDE.md` says to use `vendor/bin/phpunit`.
6. **The feature map path:** some specs refer to `docs/FEATURES.md`; the real file is `docs/FEATURE.md`.
7. ~~**No layout exists.**~~ Resolved 2026-12-08: Breeze `layouts/app.blade.php`. The welcome page was later deleted; `/` redirects to `/login`.
8. **`sessions.user_id` has no foreign key constraint** (framework default).
9. **`AGENTS.md` still holds the Laravel Boost bootstrap instructions** (Boost isn't installed).

**Recommended (not adopted):**
- A Postgres-backed CI test run.

**Waiting for the owner's approval:**
- ~~Installing Laravel Breeze.~~ Resolved: installed 2026-12-08 with approval.
- Installing Vue.js (D-14 currently says Breeze Blade without Vue).
