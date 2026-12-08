---
name: security-review
description: Focused Laravel security review of newly implemented or modified functionality. Priorities are password hashing, encryption of sensitive data, and authorized database access (server-side authorization, admin and control-panel protection, IDOR), followed by injection, mass assignment, validation, CSRF, XSS, uploads, secrets and sessions. Read-only, and it reports findings in a severity table with an overall result. Use when reviewing a change for security, or when asked for a security review.
---

# Security Review

Review the security of **the change only**: the changed code and the security controls on its path (routes, middleware, FormRequests, policies and gates, controllers, services, models, views). Never edit code, change the schema, add packages, or redesign auth. Never print real secrets or `.env` values.

## Before reviewing

1. Get the scope: the task objective, the changed files and diff, the feature, and any context or findings you were handed. Don't redo that analysis.
2. Read the feature's section of `docs/FEATURE.md`.
3. **Check what auth and authorization actually exist**, and never assume:
   - `config/auth.php` for guards and providers;
   - `composer.json` for `laravel/breeze` or other auth packages;
   - auth routes: `php artisan route:list --except-vendor --path=<segment>` shows middleware per route;
   - `app/Policies`, and gates defined in service providers;
   - any role or permission columns.
   Judge against that system; don't propose a new one.

## A. Password storage

- Passwords are hashed, **never encrypted** and never stored in plain text. Use `Hash::make` or the model's `'password' => 'hashed'` cast (as in `app/Models/User.php`). Don't double-hash a value that the cast already hashes.
- Verify passwords with `Hash::check` or `Auth::attempt`, never by comparing strings.
- Passwords are never logged, flashed, returned in JSON, or passed to Vue or Blade. `password` and `remember_token` stay hidden.
- Use the existing hashing config (`config/hashing.php` defaults); don't add custom algorithms.

## B. Encryption and sensitive data

- **Hashing** is for passwords and anything that is only ever compared. **Encryption** (`encrypted` casts, `Crypt`) is for sensitive data that must be read back later.
- Encrypt only data that has a real need for it; don't encrypt every column.
- No hard-coded keys, secrets or credentials. Read them through `config()` backed by env, and never call `env()` outside config files. `APP_KEY` is never exposed.
- Sensitive data isn't logged, isn't sent to the frontend unnecessarily, and decrypted values don't leak into responses or error pages.

## C. Database access and control-panel security (critical)

The control panel and frontend are **not** a security boundary. Every rule must hold on the server.

1. Database reads and writes go through the normal application path: route → middleware → FormRequest / policy → controller or service → Eloquent. Nothing bypasses authorization.
2. Admin and control-panel routes sit behind the existing `auth` middleware plus the project's authorization (policy, gate, `can:` middleware, or role check).
3. Changing a URL, route parameter, hidden field or request body doesn't grant access. Check route-model binding for **IDOR**: a user editing `/spaces/{space}` must be authorized for *that* record (policy check, or a query scoped to the owner).
4. Users only reach records they are allowed to see. List and index queries are scoped, not just single-record pages.
5. No sensitive operation is reachable through an unprotected route, a GET route that changes state, or a forgotten debug endpoint.
6. Use the existing authorization architecture. Recommend adding a policy only where the project has no mechanism at all, and say so.

## D. Other Laravel checks (only those relevant to the change)

- **SQL injection:** user input in `DB::raw`, `whereRaw`, `orderByRaw`, `selectRaw`, or dynamic column and sort names without an allow-list.
- **Mass assignment:** `$request->all()` passed to `create()` or `update()`, `forceFill` on user input, `$guarded = []`, or sensitive columns (`role`, `is_admin`, `user_id`, parent `*_id`) that user input can fill.
  - A sensitive column in `$fillable` or `#[Fillable]` is **not** a finding by itself when only the server sets it. In the coding-agent service template, the service sets `user_id` from `Auth::id()` and `{parent}_id` from the route-bound parent, and only `$request->validated()` is passed on.
  - Report it only when user input can actually reach it: the column appears in the Form Request rules, or unvalidated input (`$request->all()`, `$request->input()`) is passed to `create()` or `update()`, or the service lets the caller override it.
  - The service's `?int $userId` parameter counts as override only if a controller passes it request data.
- **Validation:** missing or weak rules; `exists` not scoped where ownership matters.
- **CSRF:** `@csrf` on forms, no unjustified `validateCsrfTokens(except: …)`.
- **XSS:** `{!! !!}`, Vue `v-html`, unescaped `@json` in inline scripts.
- **File uploads:** `mimes` / `max` validation, private disk by default, no user-controlled paths.
- **Secrets and env:** no `env()` outside config files.
- **Serialization:** no `unserialize()` on user input.
- **Sessions:** regenerate on login, invalidate on logout.
- **Redirects:** no redirect to a URL the user supplied without validation.

## Rules for findings

- Report only genuine issues, each with a concrete exploit path. Leave out generic hardening advice.
- Label anything that depends on code you couldn't see as **unverified**. Don't assume a permission exists or is missing.
- A localized review can't show the whole app is secure. Never claim it does.

## Output

| Severity | Category | File | Location | Vulnerability | Risk | Recommendation |
|---|---|---|---|---|---|---|
| Critical / High / Medium / Low | Passwords / Encryption / Database Access / Authorization / Other | path | line or method | the issue and how it could be exploited | potential impact | the smallest fix |

Then give the **overall result for this change**:
- **Secure**: no significant issues found.
- **Needs Attention**: only Medium or Low issues.
- **Vulnerable**: at least one Critical or High issue.
