# Soft delete, Admin delete/restore, collect payment and the Bayyara name

## 1. Description

**Requested.** The owner said several things were missing:
- editing a plan and changing its status;
- deleting a plan;
- editing or deleting a subscriber;
- collecting money from a subscriber;
- an app name, "Bayyara", with a logo.

They also asked for soft delete on all records.

Editing plans, their status, editing subscribers and per-subscription payments **already existed**. They are Admin-only for plans, and the payment form shows only while money is owed. The new work is below.

**Delivered:**
- **Soft delete** on staff, plans, subscribers, subscriptions, payments and freezes.
- **Admin delete and restore** for plans, subscribers and staff.
- **Collect payment:** one form on the subscriber page that settles their whole balance.
- **Branding:** the app is renamed **Bayyara / بيّارة** and has a new logo.

**Owner decisions** (SRS §9, 2026-12-09):

| ID | Decision |
|---|---|
| D-38 | Soft delete everywhere. Delete buttons only for plans, subscribers and staff. Payments are never deleted (BR-05). Admin restores. |
| D-39 | A deleted plan leaves the lists and new subscriptions. Existing subscriptions keep it. |
| D-40 | Deleting a subscriber is refused while they have a current subscription or owe money. |
| D-41 | Collect pays the oldest debts first. |
| D-42 | Dashboard totals keep a deleted subscriber's payments. Applied after the code review. |

**Status:** Completed with warnings. Nothing has run on PostgreSQL except the migration, and the row locks are unverified.

## 2. Edited files

**New**
- `database/migrations/2026_12_09_000009_add_soft_deletes_to_core_tables.php`: `deleted_at` on 6 tables; `deleted_by` (FK users, written as raw SQL, see GOTCHA-007) on users, plans and subscribers.
- `app/Http/Requests/Payment/CollectPaymentRequest.php`
- `app/Http/Requests/Staff/{Delete,Restore,Index}StaffRequest.php`
- `public/favicon.svg`
- Tests:
  - `tests/Feature/Payment/CollectPaymentTest.php` (20)
  - `tests/Feature/Subscriber/DeleteSubscriberTest.php` (25)

**Modified**
- **Models:** `User`, `Plan`, `Subscriber`, `Subscription`, `Payment`, `SubscriptionFreeze`. All get SoftDeletes; the relations that show names use `withTrashed()`.
- **Services:**
  - `PlanService`, `StaffService`, `SubscriberService`: delete and restore, plus the Deleted filter. `SubscriberService` also has `deleteRefusal()` and the cascade.
  - `RenewalService`: a deleted plan is refused.
  - `PaymentService`: `collect()`; `record()` now locks the subscriber first; both share `storeOn()`.
  - `DashboardService`: totals use `Payment::withTrashed()` (D-42).
- **Controllers:** `PlanController`, `SubscriberController`, `StaffController` (`destroy`, `restore`) and `PaymentController@collect`.
- **Requests:**
  - `Index{Plan,Subscriber}Request`: the Deleted view is Admin-only and reads `input()`, a security fix.
  - Unique rules now count deleted rows and ask for a restore.
- **Routes:** 7 new routes in `routes/web.php`.
- **Views:**
  - `plans/{index,show}`, `subscribers/{index,show}`, `subscribers/partials/payments`, `staff/index`.
  - Branding: `components/application-logo.blade.php` (new logo), `layouts/{app,guest,navigation}.blade.php` (logo, localized name, favicon link).
- **Translations and config:** `lang/ar.json` (strings plus "Bayyara" → "بيّارة"); `.env.example` and `.env` (`APP_NAME=Bayyara`).
- **Seeders:** the existence checks use `withTrashed()`.
- **Tests:** `NumericRouteIdsTest` and AC-15 (`AcceptanceCriteriaTest`); new cases in `PlanManagementTest` (+8), `StaffManagementTest` (+9) and `DashboardTest` (+1).
- **Docs:**
  - `docs/FEATURE.md`, `docs/ARCHITECTURE.md`;
  - `docs/GOTCHAS.md` (GOTCHA-007, GOTCHA-008);
  - `docs/plan/SRS.md` (D-38…D-42).

## 3. Relevant files

- `app/Services/SubscriptionService.php`: `markFullyPaid()` (activation, the D-29 shift, hourly), `owedBy()` and `isolatedAmount()`, which the delete refusal and collect reuse.
- `app/Http/Middleware/EnsureUserIsActive.php` and the Eloquent user provider: a soft-deleted user is not found, so they can't sign in and an open session ends.

## 4. Calls and call workflow

| Method | URI | Name | Gate |
|---|---|---|---|
| DELETE | `plans/{plan}` | `plans.destroy` | `can:manage-plans` |
| PATCH | `plans/{plan}/restore` | `plans.restore` | `can:manage-plans` |
| DELETE | `subscribers/{subscriber}` | `subscribers.destroy` | `can:toggle-subscriber` |
| PATCH | `subscribers/{subscriber}/restore` | `subscribers.restore` | `can:toggle-subscriber` |
| DELETE | `staff/{user}` | `staff.destroy` | `can:manage-staff` |
| PATCH | `staff/{user}/restore` | `staff.restore` | `can:manage-staff` |
| POST | `subscribers/{subscriber}/payments` | `subscribers.payments.collect` | auth (any staff) |

The restore routes bind deleted rows with `withTrashed()`; the controller returns 404 unless the record is actually deleted.

**Collect:** `CollectPaymentRequest` → `PaymentService::collect()`. In one transaction:
1. Lock the subscriber row.
2. Look up the form token. A replay returns the payments already recorded; a token from another subscriber is refused.
3. Total owed > 0, and the amount is no more than the total.
4. Lock the non-cancelled subscriptions, ordered by `starts_on`, then id.
5. Check the date against the latest creation day of the subscriptions the payment touches.
6. For each subscription, `storeOn()` creates a Payment and calls `markFullyPaid()` when its balance reaches 0.

**Subscriber delete:** `SubscriberService::delete()`. In one transaction, with the subscriber locked:
1. `deleteRefusal()`: refused for a current subscription or money owed.
2. Set `deleted_by`.
3. Soft-delete the subscriber's freezes, payments and subscriptions, then the subscriber.

Restore undoes exactly that.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.4 User Accounts, C.7 Staff | Staff delete and restore; deleted staff can't sign in | Medium: covered by tests |
| C.8 Subscribers | Delete with cascade, restore, unique values | Medium: covered |
| C.9 Plans | Delete and restore; name kept on old subscriptions | Low |
| C.11 Subscriptions | A deleted plan can't be renewed; a deleted subscriber's rows are hidden | Low |
| C.12 Payments | Collect; `record()` lock order | Medium: covered, plus all old payment tests |
| C.13 Dashboard | Counts leave out deleted records; totals keep their payments (D-42) | Low |
| Layout | Bayyara name and logo | Low |

## 6. Implementation guide

- **Soft delete only.** Nothing in the app hard-deletes these tables. Subscriptions still use "Cancel" and payments "Void".
- **Cascade.** The cascade on a subscriber is the only thing that soft-deletes subscriptions, payments and freezes, so restoring all of a subscriber's trashed children restores exactly what was deleted.
- **Lock order.** It is subscriber, then subscription, everywhere (`create`, `renew`, `record`, `collect`, `void`, subscriber delete). Freeze, cancel and the status command lock a single subscription, so the locks can't form a cycle.
- **Unique values.** They count deleted rows, and the message suggests a restore, so restoring never collides with a newer record.
- **Security fix.** The Index requests' `authorize()` reads `input('status')`, the same source the validator reads. With `query()`, a JSON body on a GET could bypass the Admin-only Deleted view.
- **Remember-me.** Deleting a staff member rotates their remember-me token, so an old cookie doesn't work after a restore.
- **Bayyara.** The name comes from `APP_NAME` and is shown as `__(config('app.name'))`; Arabic "بيّارة" is in `lang/ar.json`. The logo is an inline SVG (`x-application-logo`) whose leaf takes the text color. `public/favicon.svg` uses fixed colors.

## 7. Debugging guide

- `php artisan route:list --path=restore`
- Tinker: `App\Models\Subscriber::onlyTrashed()->get(['id','full_name','deleted_by'])`
- Tests:
  - `vendor/bin/phpunit tests/Feature/Payment/CollectPaymentTest.php`
  - `vendor/bin/phpunit tests/Feature/Subscriber/DeleteSubscriberTest.php`
  - `vendor/bin/phpunit --filter "delete|restor"`

| Message | Cause |
|---|---|
| "This subscriber has a current subscription …, so they can't be deleted." | D-40 |
| "The subscriber still owes …, so they can't be deleted." | D-40 |
| "A deleted subscriber already has this phone. Restore them instead." | The value belongs to a deleted record |
| "The amount is more than the total remaining balance (…)." | Collect amount is over the total owed |
| "The payment date can't be before …" | D-24 for a subscription the collection touches |
| 404 on restore | The record isn't deleted |

## 8. User guide

The Arabic end-user guide is given in the chat.

## 9. Tasks / tickets

- [x] Built by `development-leader` (plan → code → self-checks).
- [x] Code review (separate session): 1 Medium, 3 Lows.
  - Medium: dashboard totals → D-42, fixed.
  - Staff deleted list now keeps the filter when paging.
  - Duplicate checks removed from `collect()`.
  - A route comment corrected.
- [x] Security review (separate session): Needs Attention.
  - Medium: the JSON-body bypass of the Deleted lists, fixed for subscribers and plans.
  - Low: remember-me token now rotated on delete.
  - Low (accepted): the "deleted record" message only shows to signed-in staff.
- [x] Tests: `vendor/bin/phpunit` 649/649, 3459 assertions. `vendor/bin/pint --test` passes; `npm run build` passes.
- [x] Migration `000009` ran on the local PostgreSQL database; the `deleted_at` columns and `deleted_by` foreign keys are there.
- [x] Browser check (scratch SQLite, Admin, Arabic):
  - collect 50 of 70 paid the oldest first (45 + 5);
  - subscriber delete was refused with the reason shown;
  - a plan was deleted, its name stayed on subscriptions, and it was restored;
  - a subscriber was deleted (page 404) and restored;
  - a staff member was deleted and restored;
  - the login page and menu show the logo and "بيّارة".
- [ ] PostgreSQL concurrency: two payments or collects at once, and delete during a payment.
- [ ] A test that re-seeding after a delete doesn't bring demo rows back. The seeders already use `withTrashed()`.
