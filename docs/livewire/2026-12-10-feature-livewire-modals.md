# Livewire modals for add/edit forms

## 1. Description
**Requested:** use Livewire so that add/edit forms open on the same page instead of separate `/create` and `/edit` URLs.

**Delivered:** Livewire v4.4 is installed and four modal forms are built:
- subscriber add/edit;
- plan add/edit;
- staff add;
- subscription add on the subscriber page.

They use the same services and Form Requests as the old pages, which are kept as a fallback.

**Status:** Completed. There is no separate review session (the owner asked for speed).

## 2. Edited files
**Packages and setup**
- `composer.json` / `composer.lock`: `livewire/livewire` ^4.4.
- `config/livewire.php`: `inject_assets => false`.
- `resources/js/app.js`: imports `livewire.esm`, which provides the one Alpine instance.
- `layouts/{app,guest}.blade.php`: `@livewireStyles` / `@livewireScriptConfig`.

**Shared pieces**
- `app/Livewire/Concerns/ValidatesWithFormRequest.php`: runs an existing Form Request (rules, authorize, messages). It refuses guests and resets the error bag first.
- `resources/views/components/wire-modal.blade.php`: modal with `$wire.entangle`, focus trap and Escape to close.

**Components and views**
- `app/Livewire/{SubscriberForm,PlanForm,StaffForm,SubscriptionForm}.php` and their views in `resources/views/livewire/`.
- Triggers changed from links to `$dispatch('open-…-form')` buttons in:
  - `subscribers/{index,show}`;
  - `plans/{index,show}`;
  - `staff/index`.

**Translations and tests**
- `lang/ar.json`: "Close".
- New tests: `tests/Feature/Livewire/{SubscriberForm,PlanForm,StaffForm,SubscriptionForm}Test.php`.
- Updated old-link assertions in `PlanManagementTest`, `CreateSubscriptionTest`, `HourlySubscriptionTest`.

## 3. Relevant files
The services and Form Requests of each module (unchanged).

## 4. Calls and call workflow
1. Clicking a button runs `$dispatch('open-x-form', {id})`.
2. The component's `#[On]` `open()` loads the data and sets `showModal = true`.
3. Saving runs `save()` → `validateWithFormRequest()` → the service.
4. It flashes the success message and redirects to the same page, where the toast shows.

## 5. Affected features
C.7, C.8, C.9, C.11 forms. Rules are unchanged.

## 6. Implementation guide
- **Livewire bundles Alpine:** don't import `alpinejs` separately, or you get a "Cannot redefine $persist" error.
- **Opening a modal:** set the PHP property. Don't send browser events, because the re-render resets them.
- **Locked properties:** ids, `returnUrl` and the refusal flags are `#[Locked]`.

## 7. Debugging guide
- After installing a package run `composer dump-autoload` and `php artisan optimize:clear`. A cut-off install left Livewire unregistered: directives printed as text and the app returned 500.
- Tests: `vendor/bin/phpunit tests/Feature/Livewire`.

## 8. User guide
The Arabic summary is in the chat.

## 9. Tasks / tickets
- [x] `vendor/bin/phpunit` 709/709; `pint --test` passes; `npm run build` passes.
- [x] Browser check of the subscriber modal:
  - opens on the same URL;
  - shows Arabic validation errors;
  - saves and shows the toast.
- [ ] Browser check of the plan, staff and subscription modals (covered by Livewire tests only).
- [ ] Optional: remove the old `/create` and `/edit` pages once no longer needed.
