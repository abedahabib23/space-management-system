# Arabic and English interface

## 1. Description

The owner asked for every frontend page to support Arabic and English (`/quick-development restyle all page in frontend to support arabic and english`). The owner decided (2026-12-08):

- **Switch:** a button in the top bar and on the sign-in pages. The choice is remembered on the device (a cookie), with no database change.
- **Default language:** Arabic, shown right-to-left.
- **Messages:** validation errors, sign-in and password-reset messages, and success messages are all translated.
- **Arabic font:** IBM Plex Sans Arabic, through the existing Bunny fonts setup. No new npm package.

Delivered:

- **Switching:** a `locale` cookie and a `POST /locale` switch, with an Arabic default.
- **Layout:** `<html dir="rtl">` for Arabic.
- **Translations:** Arabic for all view text (`lang/ar.json`, 122 keys) and Laravel's messages (`lang/ar/{auth,passwords,pagination,validation}.php`).
- **Font:** the Arabic font is added, and letter-spacing is turned off for Arabic.
- **RTL fixes:** the select arrow, left-to-right values (phones, prices), and nav items that wrapped.

Status: **Completed with warnings**. Mail notifications aren't translated; see §9.

## 2. Edited files

- `config/app.php`: the default `locale` is `ar`; new `locales` (`['ar', 'en']`).
- `.env.example`: `APP_LOCALE=ar`.
- `bootstrap/app.php`: `SetLocale` is appended to the `web` group, before `EnsureUserIsActive`.
- `routes/web.php`: `POST /locale` (`locale.update`).
- `app/Http/Middleware/SetLocale.php` (**new**): applies a supported `locale` cookie value.
- `app/Http/Requests/Locale/UpdateLocaleRequest.php` (**new**): `locale` must be one of `app.locales`.
- `app/Http/Controllers/LocaleController.php` (**new**): sets a forever cookie and redirects back.
- `lang/ar.json` (**new**): all view strings, roles, flash messages and pagination words.
- `lang/ar/auth.php`, `passwords.php`, `pagination.php`, `validation.php` (**new**): Laravel's messages in Arabic, with Arabic field names under `attributes` and a custom phone-format message.
- `resources/views/components/locale-switch.blade.php` (**new**): the switch button, labelled in the language it switches to.
- `resources/views/layouts/app.blade.php`: the `dir` attribute, and the translated `session('success')`.
- `resources/views/layouts/guest.blade.php`: the `dir` attribute; the switch at the top of the form column.
- `resources/views/layouts/navigation.blade.php`: the switch (desktop and mobile); nav items don't wrap; tighter gaps below `lg`.
- `resources/views/components/nav-link.blade.php`: `whitespace-nowrap`.
- `resources/views/staff/index.blade.php`: the role name is translated.
- `resources/views/subscribers/{index,show}.blade.php`, `plans/show.blade.php`: `dir="ltr"` moved to an inner span (GOTCHA-003).
- `resources/views/auth/{login,forgot-password,reset-password}.blade.php`, `staff/create.blade.php`, `subscribers/partials/fields.blade.php`, `profile/partials/update-profile-information-form.blade.php`: `dir="ltr"` on email inputs.
- `resources/css/app.css`: IBM Plex Sans Arabic in `--font-sans`; the RTL select arrow (GOTCHA-002); no letter-spacing under `:lang(ar)`.
- `vite.config.js`: the Bunny `IBM Plex Sans Arabic` font (400/500/600, `arabic` subset, not preloaded).
- `phpunit.xml`: `APP_LOCALE=en`, so the existing English assertions keep working.
- `tests/Feature/LocaleTest.php` (**new**): 8 tests.
- `docs/FEATURE.md`: the feature row, new section C.10, the middleware row and the route row.
- `docs/ARCHITECTURE.md` §8: the bilingual and RTL rules.
- `docs/GOTCHAS.md`: GOTCHA-002 and GOTCHA-003.

## 3. Relevant files

- `vendor/laravel/framework/src/Illuminate/Pagination/resources/views/tailwind.blade.php`: already RTL-aware (`rtl:flex-row-reverse`); it uses the `Showing`/`to`/`of`/`results` keys.
- `vendor/laravel/framework/src/Illuminate/Translation/lang/en/*`: English still comes from Laravel's built-in files.
- `app/Http/Controllers/{Plan,Subscriber,Staff}Controller.php`: the flash keys (unchanged, English).
- `app/Http/Middleware/EnsureUserIsActive.php`: its message is translated, because `SetLocale` runs first.

## 4. Calls and call workflow

```mermaid
sequenceDiagram
    participant B as Browser
    participant W as web group
    participant L as LocaleController
    B->>W: POST /locale (locale=en, _token)
    W->>W: StartSession, CSRF, SetLocale, EnsureUserIsActive
    W->>L: UpdateLocaleRequest (locale in app.locales)
    L-->>B: 302 back + Set-Cookie locale=en (encrypted, 5 years)
    B->>W: GET same page (cookie)
    W->>W: SetLocale → app()->setLocale('en')
    W-->>B: page with lang="en" dir="ltr"
```

- An invalid value redirects back with a `locale` error and sets no cookie.
- An unsupported or missing cookie leaves the default `config('app.locale')`.

## 5. Affected features

- **All features (every page):** text, direction and font.
  - Risk is medium: a new string without an `ar.json` entry shows in English on Arabic pages.
  - The existing suite still passes in English.
- **User Accounts (C.4):** the sign-in, password-reset and verify pages are translated; the auth messages are Arabic.
- **Subscribers (C.8), Plans (C.9), Staff management (C.7):** the views are translated; validation messages and field names are Arabic; flash messages are translated where shown. Controllers are unchanged.

## 6. Implementation guide

- **Language choice:**
  - It's a cookie, not the session, so it survives sign-out (sign-out invalidates the session).
  - The cookie is encrypted by the default `EncryptCookies` middleware.
  - The switch is a POST with CSRF, so other sites can't trigger it.
- **Default:** `config('app.locale')`, which is `ar` unless `APP_LOCALE` overrides it.
- **Translation keys:**
  - The English text is the key (`__('Add plan')`), so English needs no file.
  - Arabic plurals use Laravel's 6-form rule for `ar`: 0 | 1 | 2 | 3–10 | 11–99 | 100+, by n % 100.
- **Flash messages:** controllers keep `->with('success', 'Plan Created Successfully')`; the layout shows `{{ __(session('success')) }}`. No controller or test changed.
- **RTL:**
  - The views already used logical classes. The fixes were the select arrow, `dir="ltr"` isolation for digits and Latin codes, and `whitespace-nowrap` for nav items.
  - `:lang(ar) { letter-spacing: normal !important }` is unlayered, so it beats Tailwind's `tracking-*` utilities. Tracking breaks Arabic joining.
- **Font:** Instrument Sans comes first in the stack (Latin), and Arabic letters fall back to IBM Plex Sans Arabic. The Arabic font isn't preloaded; `unicode-range` downloads it only when Arabic text appears.
- **Adding a language:** add it to `app.locales`, add `lang/<code>.json` and `lang/<code>/*.php`, and extend the two-language `locale-switch` component (it currently switches to "the other" language).
- **Adding a page or field:** wrap text in `__()`, add the Arabic to `lang/ar.json`, and add the field name to `lang/ar/validation.php` `attributes`.

## 7. Debugging guide

- A page is English when it should be Arabic:
  - Check `APP_LOCALE` in `.env` (an env value overrides the config default).
  - Check for a `locale` cookie in the browser.
  - Run `php artisan config:clear` if the config is cached.
- One phrase stays English: its key is missing from `lang/ar.json`, or doesn't match exactly (punctuation and the curly `’` count).
- Wrong Arabic plural: check the 6 forms in the `ar.json` value, in the order 0 | 1 | 2 | 3–10 | 11–99 | 100+.
- Route: `php artisan route:list --path=locale`.
- Tests:
  - `vendor/bin/phpunit tests/Feature/LocaleTest.php`
  - `vendor/bin/phpunit --filter=test_validation_errors_and_field_names_are_in_arabic`
- Missing Arabic letters or a fallback font: run `npm run build` (it downloads the Bunny font at build time, so it needs network).

## 8. User guide

- The app opens in **Arabic**, right-to-left.
- To switch:
  - **English:** click **English** in the top bar (on a phone, next to the menu button) or at the top of the sign-in page.
  - **Back to Arabic:** click **العربية**.
- You stay on the same page. The choice is remembered on that device and browser, including after you sign out.
- Anyone can switch, including on the sign-in page before signing in.
- Errors, confirmations ("تمت إضافة الخطة بنجاح") and sign-in messages appear in the chosen language.
- Phone numbers and prices stay in Western digits, left-to-right. Names, features and notes show exactly as entered.

## 9. Tasks / tickets

- [x] Locale cookie, switch route, middleware and Form Request.
- [x] Arabic default; `dir="rtl"` in both layouts.
- [x] Arabic translations for all view keys (checked by script against every `__()` and `trans_choice()` key in `resources/views`) and Laravel's messages.
- [x] IBM Plex Sans Arabic via Bunny; no letter-spacing for Arabic.
- [x] RTL fixes: the select arrow, LTR value isolation, email inputs, nav wrapping.
- [x] `tests/Feature/LocaleTest.php`: 8/8 pass.
- [x] Full `vendor/bin/phpunit`: 229/229 pass (888 assertions). `vendor/bin/pint` passes. `npm run build` succeeds.
- [x] Browser check in Arabic on a local scratch DB:
  - pages: dashboard, plans (list, page, edit), subscribers (list with pagination, page, add with errors), staff (list, add), profile, sign-in (wrong password);
  - widths: 800px, 1280px (sign-in) and 375px mobile, with no horizontal overflow on any page;
  - switching to English and back, and the choice surviving sign-out.
- [x] Local `.env` changed to `APP_LOCALE=ar` at the owner's request. `php artisan tinker` now reports the locale `ar`.
- [ ] Not checked on PostgreSQL. No database change was made.
- [ ] Not shown in Arabic: password-reset emails and the email-verification notification. Their mail templates come from Laravel's framework, and no mail was sent in this check.
- [ ] The Staff, Profile and Dashboard pages still use the older Breeze look. They're translated and RTL-correct, but not restyled.
