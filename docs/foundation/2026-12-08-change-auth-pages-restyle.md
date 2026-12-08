# Auth pages restyle

## 1. Description

The owner asked for a restyle of the Auth pages, using the `frontend-design` skill. Breeze's default look (grey card, Laravel logo) was replaced with a design specific to this app. Wide screens show a two-column page: on the left, a pine-green panel with a line drawing of a coworking floor plan, where a few desks fill in tape yellow on load; on the right, a plain left-aligned form. Small screens show the form only. The copy was rewritten for a staff-only app, which has no public registration.

**Status:** Completed.

## 2. Edited files

- `resources/css/app.css`: 6 theme colors (`pine`, `pine-soft`, `sage`, `tape`, `paper`, `rule`), the `.ui-label`, `.ui-input`, `.ui-button` and `.ui-link` (named `.auth-*` at first; renamed 2026-12-08 when the app pages started using them) component classes, and the desk fill-in animation, which is turned off under `prefers-reduced-motion`.
- `resources/views/layouts/guest.blade.php`: rewritten as a two-column layout with the floor-plan SVG (decorative, `aria-hidden`) and the optional `heading` and `intro` slots. The `<title>` now includes the page heading.
- `resources/views/auth/login.blade.php`: new markup and copy. "Forgot password?" sits next to the Password label, and the button reads "Sign in".
- `resources/views/auth/forgot-password.blade.php`: new markup and copy, plus a "Back to sign in" link.
- `resources/views/auth/reset-password.blade.php`: new markup and copy.
- `resources/views/auth/confirm-password.blade.php`: new markup and copy.
- `resources/views/auth/verify-email.blade.php`: new markup. The copy no longer says "Thanks for signing up", because there is no public sign-up.

## 3. Relevant files

- `resources/views/components/{text-input,primary-button,input-label}.blade.php`: deliberately **not** changed, because the profile and staff pages use them too. The auth pages use the `.auth-*` classes instead.
- `resources/views/components/{input-error,auth-session-status}.blade.php`: still used by the auth pages, with colors overridden through the `!` important modifier.
- `app/View/Components/GuestLayout.php`: renders `layouts.guest`. The named slots are passed through without changes.
- `tests/Feature/Auth/*`: cover the auth flows. None of them assert on the page text.

## 4. Calls and call workflow

Not applicable. Routes, controllers and requests are unchanged. The same routes (`login`, `password.request`, `password.reset`, `password.confirm`, `verification.notice`) render the same views, through `<x-guest-layout>`.

## 5. Affected features

- **C.4 User Accounts** (`docs/FEATURE.md`): only the look and copy of the login, password-reset, confirm-password and verify-email pages changed. Regression risk is low: form field names, actions, CSRF tokens and `autocomplete` attributes are unchanged.
- The logged-in pages (`layouts/app`) are unaffected.

## 6. Implementation guide

- **Design idea:** the product is a workspace, so the page opens on a drawing of one. Desks in "floor tape" yellow are the one memorable element; everything else stays quiet (one font, no card, no shadow).
- **Font:** Instrument Sans, the app's existing font. No new font was added.
- **Theme colors** live in `@theme` in `resources/css/app.css`, so they're available as normal utilities (`bg-pine`, `text-tape`…).
- **The floor plan** is drawn inline in `layouts/guest.blade.php`. The desk grid comes from `$deskCols` × `$deskRows`, and `$taken` lists the filled desks in the order they animate. It's illustration, not live data.
- **Adding a new guest page:** use `<x-guest-layout>` with `<x-slot:heading>` and `<x-slot:intro>`, and the `.ui-label`, `.ui-input`, `.ui-button` and `.ui-link` (named `.auth-*` at first; renamed 2026-12-08 when the app pages started using them) classes.
- **Accessibility:** focus rings are visible on inputs, buttons and links (checked with the keyboard), and every label has a `for` attribute. The decorative SVG is hidden from screen readers, and motion respects reduced-motion.

## 7. Debugging guide

- **Styles missing:** run `npm run build` (or `composer run dev`). The classes come from `resources/css/app.css` and need a fresh build.
- **The desks show no yellow:** the animation runs for about 1.5 s after load. The tab must be in the foreground, because a background tab pauses animations.
- **The name shows "Laravel":** the layout prints `config('app.name')`. Set `APP_NAME` in `.env`.
- **Tests:** run `vendor/bin/phpunit tests/Feature/Auth`.

## 8. User guide

- Staff open `/login` and sign in with the email and password an admin created for them. There's no sign-up link.
- "Forgot password?" next to the Password field leads to `/forgot-password`, which emails a reset link. The link opens the "Choose a new password" page.
- Error messages show in red under the matching field. The "inactive account" message shows above the form.

## 9. Tasks / tickets

- [x] Restyle the guest layout and the 5 auth pages.
- [x] `npm run build` succeeded (`✓ built in 5.15s`).
- [x] `vendor/bin/phpunit tests/Feature/Auth` gave 39 tests passing, 75 assertions.
- [x] Browser check on a scratch SQLite database (`php artisan serve`):
  - login at 1280×800, with the desk animation, a failed-login error and keyboard focus on the button;
  - forgot-password at 375×812 (mobile).
- [x] `APP_NAME="Space Management"` set in `.env` and `.env.example` (owner approved). `config('app.name')` now returns "Space Management".
- [ ] Reset-password, confirm-password and verify-email weren't opened in the browser. They use the same classes and passed the tests.
