---
name: functional-unit-testing
description: Focused PHPUnit testing for newly implemented or modified functionality in this Laravel app. It uses unit tests for isolated logic and functional (feature) tests for HTTP and application behavior, reuses existing coverage, adds only missing meaningful tests, and runs the narrowest test set the risk allows. Use when writing or running tests for a change, or when asked to test a feature.
---

# Functional and Unit Testing

The goal is to prove the changed behavior works, **not to maximize the number of tests**. Test only what the task added or changed.

## Before writing tests

1. Get the scope: the task objective, acceptance criteria, changed files, the feature, and any context you were handed.
2. Read the feature's section of `docs/FEATURE.md`.
3. Confirm the setup, and never assume it:
   - PHPUnit 12 (`phpunit.xml`), with **no Pest**; don't add Pest or any other framework;
   - Unit and Feature suites;
   - tests use in-memory SQLite and `array` / `sync` drivers.
4. **Read the existing tests for this feature** (search `tests/` for the class, route or model name). Work out what is already covered, and extend or update an existing test before writing a new one.
5. Read the code under test: the route (`php artisan route:list --except-vendor --path=<segment>`), the FormRequest, the policy, the controller or service, and the model and factory.

## Unit vs functional

**Unit tests** go in `tests/Unit/<Area>/<Thing>Test.php` and cover isolated logic: service methods, calculations, conditions, utilities, enums.
- Extend `PHPUnit\Framework\TestCase` for pure PHP, as `tests/Unit/ExampleTest.php` does.
- Extend `Tests\TestCase` only when the logic needs the container or database.
- Don't unit-test thin controllers, Eloquent itself, or framework behavior.

**Functional tests** go in `tests/Feature/<Area>/<Thing>Test.php`, extend `Tests\TestCase`, and test through HTTP:
- routes, controllers and form submissions;
- auth and authorization;
- validation;
- database persistence and relationships;
- CRUD;
- status codes and redirects.

This is a **web** app:
- Use `get`, `post`, `put` / `patch`, `delete` with `actingAs($user)`.
- Assert:
  - responses with `assertOk`, `assertRedirect(route(...))`, `assertForbidden`, `assertNotFound`;
  - session and validation with `assertSessionHas`, `assertSessionHasErrors([...])`;
  - views with `assertViewIs`.
- Use `getJson` / `postJson` only for endpoints that really return JSON.

## Choosing scenarios

Cover only what applies to this change:
- the success path;
- expected failures;
- validation failures for the important rules;
- authentication: guests are redirected to login, but only if auth routes exist (check first);
- authorization: another user gets 403 or 404 and can't read or change the record;
- relevant boundaries;
- persistence (`assertDatabaseHas` / `assertDatabaseMissing`, `assertModelExists`, `assertSoftDeleted`);
- the relationships that matter.

Don't force every category into every task. Don't add duplicate scenarios, many combinations of equivalent inputs, regression tests for untouched features, or tests of implementation details.

## Database tests

- Use `RefreshDatabase` when a test touches the database.
- Build data with the existing model factories, keeping setup minimal and creating only the records the test needs.
- Check the persisted state, the relationships, updates and deletes where they apply, and that an unauthorized request changed **nothing**.
- If a needed factory or state doesn't exist, report it as blocking. Don't change application code to make testing easier.

## Test quality

- Assert observable behavior.
- Tests must be deterministic (no reliance on the clock, randomness or order unless fixed) and independent.
- Mock only external boundaries (mail, queues, HTTP via `Mail::fake()`, `Queue::fake()`, `Http::fake()`), not the code under test.
- Name methods after behavior: `test_owner_can_update_space`, `test_guest_is_redirected_to_login`.
- Use meaningful assertions, without redundant ones. Never weaken or delete an existing assertion.

## Running tests

Use `vendor/bin/phpunit`, not `php artisan test` (it stalled on this machine). Run the narrowest set:

| Change | Run |
|---|---|
| One service or class | Its unit test: `vendor/bin/phpunit tests/Unit/<path>` |
| One route or controller | Its feature test file, or `--filter=<Class>` |
| One CRUD flow | The success, validation and authorization tests for that flow |
| Shared functionality | Also the tests of its direct consumers |

Run the full suite only when the risk justifies it (a shared core, a schema change, or narrow runs that hint at a broader regression).

For each failure, classify it as one of:
- **test bug**: fix the test;
- **production defect**: report it with the file, the expected vs actual behavior, and the failing test; don't modify production code;
- **pre-existing or unrelated**: report it;
- **environment**: report it.

## Report

- Tests created; existing tests updated.
- Tests run: the exact commands, passed and failed counts, and failure output quoted. List unit and functional results separately.
- Production defects found.
- Relevant scenarios left uncovered, and why.
- Blocking issues.

Never claim a test passed unless it ran.
