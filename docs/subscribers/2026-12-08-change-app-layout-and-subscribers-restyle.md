# App layout and Subscribers pages restyle

## 1. Description

The owner asked for the Subscribers pages to be restyled to match the login page, using the `frontend-design` skill, and chose to include the shared app layout (top bar and page header) in the scope. Delivered:
- **Top bar:** dark pine, with the app name in place of the Laravel logo. The active link is underlined in tape yellow.
- **Background and headings:** page headings sit on the paper background, with no white bar and no shadow.
- **Subscribers pages:** the 4 pages are rebuilt with white panels, a thin rule and no shadow, sentence-case table headers, and a status shown as a "desk" marker: filled tape yellow for Active, an outline for Inactive.

Staff, Profile and Dashboard pick up the new top bar and header automatically. Their content keeps the old Breeze style.

**Status:** Completed.

## 2. Edited files

- `resources/css/app.css`:
  - `.auth-*` classes renamed to `.ui-*`, because the app now uses them too;
  - added `.ui-textarea`, `.ui-select`, `.ui-button-quiet`, `.ui-button-danger`, `.ui-panel`, `.ui-desk` and `.ui-desk-on`.
- `resources/views/auth/{login,forgot-password,reset-password,confirm-password,verify-email}.blade.php`: class rename only.
- `resources/views/layouts/app.blade.php`:
  - paper background, and the header without the white bar;
  - the success flash now has a desk marker, and keeps `role="status"`.
- `resources/views/layouts/navigation.blade.php`:
  - pine bar, with the app name as the home link;
  - sage and white text in both menus;
  - the menu button now has `aria-label` and `aria-expanded`.
- `resources/views/components/nav-link.blade.php`, `responsive-nav-link.blade.php`: tape marker for the active link, `aria-current="page"`. Only the navigation uses these components.
- `resources/views/subscribers/index.blade.php`:
  - a count under the heading;
  - inline filters, and a "Clear" link shown only while a search or filter is active;
  - separate empty states for "no subscribers yet" and "no match";
  - desk status markers;
  - only the Edit link per row (the name links to the detail page);
  - `relative overflow-x-auto`, see §7.
- `resources/views/subscribers/create.blade.php`, `edit.blade.php`:
  - a back link and a large heading;
  - the form in a `ui-panel`;
  - buttons "Add subscriber" and "Save changes".
- `resources/views/subscribers/partials/fields.blade.php` (**new**): the four fields shared by the add and edit forms, plus a hint under Phone.
- `resources/views/subscribers/show.blade.php`:
  - the status as a desk marker under the name;
  - the buttons Edit (quiet), Activate (primary) and Deactivate (danger outline);
  - details in one panel;
  - Subscriptions and Payments side by side on wide screens.
- `docs/ARCHITECTURE.md` §8: the visual system, and the rule to use `ui-*` classes on new pages.
- `docs/GOTCHAS.md`: GOTCHA-001, the `sr-only` overflow.
- `docs/foundation/2026-12-08-change-auth-pages-restyle.md`: class names updated after the rename.

## 3. Relevant files

- `resources/views/staff/index.blade.php`, `profile/*`, `dashboard.blade.php`: use the restyled layout. Their own markup wasn't changed.
- `resources/views/components/{input-error,dropdown,dropdown-link}.blade.php`: still used, not changed.
- `tests/Feature/Subscriber/*`, `tests/Feature/Staff/*`: assert on route URLs, `role="status"` and some texts. The kept texts include "No subscriptions yet.", "No payments yet.", "Active" and "Dashboard".

## 4. Calls and call workflow

Not applicable. No routes, controllers, requests or queries changed. The same views render the same data.

## 5. Affected features

- **C.8 Subscribers:** look and copy only. Risk: low. Form field names, actions, `@csrf`/`@method`, `@can` checks and the confirm dialogs are unchanged.
- **C.7 Staff Management, C.4 User Accounts (profile), dashboard:** new top bar and header only. Risk: low.
- **C.4 auth pages:** class rename only. Risk: very low.

## 6. Implementation guide

- **One visual system:** the same palette and classes as the login page. The memorable element is the "desk" status marker, taken from the floor plan on the login page.
- **New pages** should use `<x-app-layout>`, an `<h1 class="text-3xl font-semibold tracking-tight">` in the header slot, and `ui-*` classes for forms, buttons and panels (see `docs/ARCHITECTURE.md` §8).
- **The fields partial** removes the duplication between the add and edit forms. It receives `$subscriber`, or `null` when adding.
- **Laravel's pagination view** is the framework default and wasn't restyled.

## 7. Debugging guide

- **Styles missing:** run `npm run build` (or `composer run dev`).
- **The page scrolls sideways on mobile:** a table's `sr-only` text is escaping its scroll wrapper. Add `relative` to the wrapper. See `docs/GOTCHAS.md` GOTCHA-001.
- **Tests:**
  - `vendor/bin/phpunit tests/Feature/Subscriber` covers the subscriber pages;
  - `vendor/bin/phpunit` covers the full suite, including the layout on every page.

## 8. User guide

- **Subscribers** in the top bar opens the list. Search by name or phone, filter by status, then use **Search**. **Clear** resets the search and filter.
- **Add subscriber** opens the form. Spaces, dashes and brackets in the phone number are removed on save.
- Click a name to open its page. **Edit** changes the details. An Admin also sees **Activate** or **Deactivate**, with a confirm dialog.
- A filled yellow marker means Active; an outline means Inactive.

## 9. Tasks / tickets

- [x] Restyled the app layout, the navigation and the 4 Subscribers pages.
- [x] Renamed `.auth-*` to `.ui-*`, and updated every use (5 auth views).
- [x] `npm run build` succeeded (`✓ built in 911ms` after the last change).
- [x] `vendor/bin/phpunit` gave 143 tests passing, 510 assertions.
- [x] Browser check on a scratch SQLite database:
  - list, pagination, detail and add pages at 1024×768;
  - a duplicate-phone error on the add form;
  - the list and the open menu at 375×812;
  - the mobile overflow found and fixed (`scrollWidth` 828 → 375).
- [x] The Staff list had the same mobile overflow (608 px at 375). Fixed at the owner's request with `relative` on its table wrapper (`resources/views/staff/index.blade.php`). Verified 375 px in the browser; `vendor/bin/phpunit tests/Feature/Staff` passes (22 tests).
- [ ] Staff, Profile and Dashboard content still uses the old Breeze style.
- [ ] Laravel's pagination view isn't restyled.
- [ ] The edit page wasn't opened in the browser. It uses the same partial as the add page.
