# UI/UX restyle: icons, SweetAlert2 dialogs and toasts

## 1. Description

**Requested:** restyle every Blade page with the eye of a frontend and UI/UX expert, adding icons, SweetAlert dialogs and toasts.

**Owner choices (2026-12-10):**
- SweetAlert2 for both the dialogs and the toasts. It is the only new package, and the owner approved it.
- Lucide icons copied in as inline SVG, so nothing extra is installed.
- Keep the top bar.
- The Bayyara identity: pine green and paper, with the citrus orange as the accent.

**Delivered:**
- A small design system: tokens, components and CSS classes, documented in `docs/ui/design-system.md`.
- SweetAlert2 confirm dialogs in place of every native `confirm()`.
- Toasts in place of the success banner.
- All 44 views restyled to the system.

**No form, route, permission, field or data path changed.**

**Status:** Completed.

## 2. Edited files

**New**
- `resources/views/components/icon.blade.php`: about 60 Lucide icons as an inline-SVG map. Direction icons flip in RTL. An unknown name throws outside production.
- `resources/views/components/status-badge.blade.php`: subscription, payment and freeze status, or active/inactive, shown as tone + icon + label.
- `resources/views/components/{page-header,card,empty-state}.blade.php`
- `resources/js/ui.js`: SweetAlert2 confirm for `form[data-confirm]` and toasts from `[data-toast]`. All text is set as plain text.
- `docs/ui/design-system.md`, and this report.

**Modified**
- `package.json`, `package-lock.json`: `sweetalert2` ^11.26.26, a dev dependency bundled by Vite.
- `resources/css/app.css`:
  - citrus and status-tone `@theme` tokens;
  - classes `ui-card`, `ui-table`, `ui-badge-*`, `ui-icon-tile`, `ui-icon-button`, `ui-button-sm`, `ui-button-danger-solid`, `ui-meta-label`;
  - unlayered SweetAlert2 overrides;
  - the unused `ui-panel`, `ui-desk` and `ui-button-citrus` removed;
  - `focus:outline-hidden` instead of `focus:outline-none`.
- `resources/js/app.js`: imports `ui.js`.
- `resources/views/layouts/app.blade.php`:
  - `window.BayyaraUi` holds the dialog labels;
  - the flash message becomes a hidden `data-toast` element with `role="status"`;
  - errors in the default bag produce an error toast.
- `layouts/navigation.blade.php`, `components/{nav-link,responsive-nav-link,dropdown-link}`: icons, a citrus underline on the active page, and the menu toggle uses `x-icon`.
- `layouts/guest.blade.php`, `auth/*`, `profile/*`, `staff/*`, `dashboard.blade.php`, `subscribers/*`, `plans/*`, `subscriptions/*`: restyled.
- Breeze components restyled: `primary-button`, `secondary-button`, `danger-button`, `text-input`, `input-label`, `input-error`, `auth-session-status`, `dropdown`, `modal`.
- `lang/ar.json`: "Go back" (تراجع), "Some details need your attention.", "Contact details", "Payment history", "View", "Confirm".
- Tests: the `onsubmit="return confirm("` assertions became `data-confirm="` in `PlanManagementTest`, `StaffManagementTest` and `DeleteSubscriberTest`. New UI tests were added by test-engineer (see §9).

## 3. Relevant files

- `resources/views/subscribers/index.blade.php`: the reference page the other pages copy.
- `app/Enums/{SubscriptionStatus,PaymentStatus,FreezeStatus}.php`: their `label()` is used by `x-status-badge`.

## 4. Calls and call workflow

No server path changed. On the client:
1. A `submit` on a form with `data-confirm` is caught (capture phase) and SweetAlert2 asks the question.
2. On confirm, the form is submitted again with `requestSubmit()`, falling back to `submit()`.
3. A one-time flag lets that single submission through, then is cleared, so a double click or a page restored with Back asks again.

On page load, every `[data-toast]` element becomes a toast. Without JavaScript, forms submit as before and the server still checks everything.

## 5. Affected features

Every page (C.4 to C.13) changed its look only. Regression risk is low:
- all 649 existing tests pass, plus the new UI tests;
- a guard test fails if a native `confirm()` returns.

## 6. Implementation guide

- **Building pages:** follow `docs/ui/design-system.md`, using `x-page-header`, `x-card`, `ui-table`, `x-status-badge`, `x-empty-state`, and icon buttons with a `title` and an sr-only label.
- **Colors:** use the `@theme` tokens; never write raw hex values in views.
- **Adding an icon:** paste the inner SVG of a Lucide icon into the map in `components/icon.blade.php`.
- **Confirm dialogs:** add `data-confirm`, plus `data-confirm-button` and `data-confirm-tone="danger"` for destructive actions, right after `action`.
- **Security:** SweetAlert2 renders `title`, `html` and the button texts as HTML. `ui.js` uses `titleText` and `text`, and sets the button labels with `textContent`. Keep it that way.
- **Why the SweetAlert2 CSS is unlayered:** its CSS is injected unlayered at runtime, and layered rules always lose to unlayered ones.

## 7. Debugging guide

| Symptom | Cause |
|---|---|
| No dialog on a form | The `data-confirm` attribute is missing or misspelled. The guard tests list the forms. |
| Dialog shows the browser's default look | The `@layer` vs unlayered issue above. Keep the overrides outside `@layer`. |
| A new utility class has no effect | `npm run build` wasn't run. Tailwind scans `resources/views` and `resources/js`. |
| "Unknown icon [x]" | Typo in `<x-icon name>`, or the icon isn't in the map yet. |

## 8. User guide

The Arabic end-user guide is given in the chat.

## 9. Tasks / tickets

- [x] Design system, components, SweetAlert2 dialogs and toasts.
- [x] All 44 views restyled (the main session plus three coding agents in parallel).
- [x] Browser check, in Arabic and English:
  - the 20 main pages at 375 px: no horizontal overflow;
  - dashboard, subscriber page, plans and subscriptions at 800 px;
  - a real deactivate → confirm → toast flow;
  - the delete dialog shows «تراجع» and «حذف».
- [x] Code review (separate session): 2 Medium, 17 Low.
  - Medium: the double-submit/back-cache flag in `ui.js` → fixed.
  - Medium: raw hex colors → `@theme` tokens.
  - Lows fixed:
    - neutral «تراجع» button label;
    - neutral error toast text;
    - "Saved." now has `role="status"`;
    - dead CSS removed;
    - redundant `text-red-700!` removed;
    - `outline-hidden` for focus;
    - long page titles wrap instead of being cut;
    - unknown icon names throw;
    - menu toggle uses icons;
    - empty freeze history uses `x-empty-state`;
    - toast icon no-op fixed;
    - docs updated.
  - Lows left as they are:
    - the restyled but unused Breeze components;
    - the duplicated initial-avatar markup;
    - lazy-loading SweetAlert2 (about 40 kB gzip on every page).
- [x] Security review (separate session): one latent Low. SweetAlert2 renders button labels as HTML, so they are now set as text.
- [x] UI tests (test-engineer), 15 new in `tests/Feature/Ui/{ConfirmDialogTest,LayoutUiTest,IconComponentTest}.php`:
  - every confirm form has the right tone;
  - a guard test fails if `onsubmit=` or `confirm(` comes back in any view;
  - flash and error toasts, in English and Arabic;
  - the dialog labels;
  - the icon component.
- [x] `vendor/bin/phpunit` 664/664. `npm run build` and `vendor/bin/pint --test` pass.
- [ ] Optional: lazy-load SweetAlert2 only on pages that need it.
