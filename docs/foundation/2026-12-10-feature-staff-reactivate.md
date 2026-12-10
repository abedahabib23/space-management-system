# Reactivate a deactivated employee

## 1. Description

**Requested:** a button to reactivate a deactivated employee. Until now that was only possible from tinker.

**Delivered:** an "Activate" button on the staff list, shown next to each deactivated employee. It asks for confirmation, then lets the employee sign in again.

**Status:** Completed.

## 2. Edited files

- `app/Http/Requests/Staff/ActivateStaffRequest.php` (new): extends `DeactivateStaffRequest`, so it uses the same rule (`manage-staff`, an Employee, never yourself).
- `app/Services/StaffService.php`: new `activate()` sets `is_active = true`.
- `app/Http/Controllers/StaffController.php`: new `activate()` flashes "Employee Activated Successfully".
- `routes/web.php`: `PATCH staff/{user}/activate` (`staff.activate`) in the `can:manage-staff` group.
- `resources/views/staff/index.blade.php`: the Activate button (`user-check` icon, confirm dialog without the danger tone) for an inactive Employee; active Employees keep the Deactivate button.
- `lang/ar.json`: the confirm question and the flash message in Arabic.
- Tests:
  - `tests/Feature/Staff/StaffManagementTest.php` (+5);
  - `tests/Feature/Acceptance/AcceptanceCriteriaTest.php` (AC-15 now covers `staff.activate`);
  - `tests/Feature/NumericRouteIdsTest.php` (+1);
  - `tests/Feature/Ui/ConfirmDialogTest.php` (+1).
- `docs/FEATURE.md`: C.7 and the route tables.

## 3. Relevant files

- `app/Http/Middleware/EnsureUserIsActive.php`, `app/Http/Requests/Auth/LoginRequest.php`: an inactive user can't sign in, and an active one can.

## 4. Calls and call workflow

`PATCH /staff/{user}/activate` → `auth`, `can:manage-staff` → `ActivateStaffRequest::authorize()` → `StaffController@activate` → `StaffService::activate()` → redirect to `staff.index` with the success toast.

## 5. Affected features

C.7 Staff management (new action); C.4 sign-in (a reactivated employee can sign in again). Regression risk: low, covered by tests.

## 6. Implementation guide

Activating mirrors deactivating, so the same request rules apply: Admins can't change Admins or themselves. A deleted employee is restored with Restore, not Activate; restoring doesn't change `is_active`.

## 7. Debugging guide

- `php artisan route:list --path=staff`
- `vendor/bin/phpunit --filter=reactivat`
- A 403 means the target isn't an Employee, is yourself, or the user isn't an Admin.

## 8. User guide

The Arabic guide is in the chat.

## 9. Tasks / tickets

- [x] Route, request, service, controller, button, Arabic strings.
- [x] Tests: the affected suites pass, 109/109; the full `vendor/bin/phpunit` passes, 672/672. `pint --test` passes and `npm run build` succeeds.
- [x] Browser check (scratch, Arabic): Activate → confirm dialog «إعادة تفعيل هذا الموظف؟…» → toast «تم تفعيل الموظف بنجاح» → the status shows فعّال and Deactivate is back.
- [ ] Not reviewed in separate sessions: a small change that reuses the deactivate rules. AC-15 covers the new route.
