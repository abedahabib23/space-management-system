# Demo seeders and the PostgreSQL switch

## 1. Description

**Requested:** set the project up on PostgreSQL. The owner created the `space_management` database in pgAdmin. The request was also to add a seeder for each model.

**Delivered:**
- `.env` points to PostgreSQL. All 13 migrations ran there; the owner ran them.
- Six demo seeders, one per model. `DatabaseSeeder` calls them outside production, after `AdminSeeder`.

**Status:** Completed with warnings. The demo data hasn't been seeded into PostgreSQL yet, because `.env` still needs `ADMIN_NAME`, `ADMIN_EMAIL` and `ADMIN_PASSWORD`. The automated tests still run on in-memory SQLite.

## 2. Edited files

- `database/seeders/UserSeeder.php` (new): 3 demo Employees, one of them deactivated, with emails `@demo.test` and the `UserFactory` default password.
- `database/seeders/PlanSeeder.php` (new): 5 plans:
  - hot desk monthly, dedicated desk monthly, private office quarterly;
  - a day pass;
  - an inactive weekly plan.
- `database/seeders/SubscriberSeeder.php` (new): 30 subscribers with Arabic names. The last 2 are deactivated.
- `database/seeders/SubscriptionSeeder.php` (new): every status, with dates relative to today, plus:
  - 3 ending within 7 days;
  - a renewal chain and an open renewal;
  - a day pass.
- `database/seeders/PaymentSeeder.php` (new):
  - full payments, and two-part payments for prices of 100 or more;
  - a partial payment on the first subscription awaiting payment;
  - one expired subscription left with a balance;
  - one voided duplicate payment.
- `database/seeders/SubscriptionFreezeSeeder.php` (new):
  - a running freeze for each frozen subscription;
  - one ended 3-day freeze, which moves that subscription's end date;
  - one planned freeze.
- `database/seeders/DatabaseSeeder.php`: runs `AdminSeeder`, then the demo seeders, but only outside production.
- `tests/Feature/Database/DemoSeederTest.php` (new): 5 tests.
- `tests/Feature/Database/AdminSeederTest.php`: the "only the Admin" test now checks for exactly one Admin and no Breeze test user, because demo staff are added outside production.
- `.env` (not committed):
  - `DB_CONNECTION=pgsql`, host, port, database and user set;
  - `DB_PASSWORD` left for the owner;
  - empty `ADMIN_*` keys added.
- `docs/FEATURE.md` (C.4): the demo seeders.

## 3. Relevant files

- `database/factories/*`: the seeders reuse `UserFactory` and `SubscriberFactory`, and set everything else explicitly.
- `app/Services/SubscriptionService.php`: `startPeriod()` is the model for the snapshots copied from the plan.
- `config/auth.php`: `seed_admin`.

## 4. Calls and call workflow

`php artisan db:seed` → `DatabaseSeeder` → `AdminSeeder`, then, outside production:
1. `UserSeeder`
2. `PlanSeeder`
3. `SubscriberSeeder`
4. `SubscriptionSeeder`
5. `PaymentSeeder`
6. `SubscriptionFreezeSeeder`

Each seeder depends on the ones before it.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.4 User Accounts (`AdminSeeder`) | `DatabaseSeeder` now also seeds demo data outside production | Low: production is guarded and tested |
| All modules | Demo data only; no application code changed | None |

## 6. Implementation guide

- **Following the rules.** The demo data obeys the business rules:
  - active, scheduled and frozen subscriptions are paid in full;
  - payment dates fall between the day the subscription was added and today;
  - freeze days stay within the plan's limit;
  - no subscriber has a renewal while owing money.

  A test runs the daily command over the seeded data and checks that nothing changes.
- **Dates move with today**, so the lists (ending within 7 days, balance, frozen) always have rows.
- **Safety:**
  - every demo seeder refuses to run in production;
  - each one skips a table that already has data, so a second `db:seed` adds nothing;
  - the subscriber-based seeders need an empty table.
- **Records are written with `forceFill`** because the models allow no mass assignment.

## 7. Debugging guide

- "AdminSeeder: missing environment variables": fill in `ADMIN_*` in `.env`.
- "… run UserSeeder … first; skipped": run the whole `php artisan db:seed`, not a single class.
- To start over locally: `php artisan migrate:fresh --seed`. **This deletes all data.**
- Tests: `vendor/bin/phpunit tests/Feature/Database`

## 8. User guide

1. In `.env`, fill in `DB_PASSWORD` and `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`. The password needs at least 8 characters.
2. Run `php artisan db:seed`.
3. Sign in with the Admin account. Demo Employees, such as `lina@demo.test`, sign in with the `UserFactory` default password (local only).

## 9. Tasks / tickets

- [x] `.env` points to PostgreSQL; the migrations ran on PostgreSQL.
- [x] Six demo seeders plus `DatabaseSeeder`.
- [x] Tests: `vendor/bin/phpunit tests/Feature/Database` 31/31; the full suite `vendor/bin/phpunit` 545/545, 2860 assertions; `pint --test` passes.
- [ ] Seed PostgreSQL (`php artisan db:seed`) once `ADMIN_*` is filled in.
- [ ] Run the test suite on PostgreSQL with a separate test database. `RefreshDatabase` would wipe `space_management`.
- [ ] Concurrency checks on PostgreSQL (row locks).
