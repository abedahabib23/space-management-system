# Bayyara UI design system

The rules every Blade page follows. The reference page is `resources/views/subscribers/index.blade.php`; copy its patterns.

## Identity

- **Colors:** Tailwind tokens from `resources/css/app.css` `@theme`.
  - `pine` (#1e3b35): ink, primary buttons, the top bar.
  - `pine-soft`, `sage`: secondary ink and muted text on dark backgrounds.
  - `paper` (#f4f6f2): the page background.
  - `rule` (#c6cfca): borders.
  - `citrus` (#e7862b), `citrus-deep`, `citrus-soft`: **the Bayyara accent**, used sparingly. It appears in the active nav underline, the icon tiles and rare highlights such as key numbers. Never use it for body text.
  - `tape` (#e9b93a): only the login floor plan.
- **Type:** Instrument Sans + IBM Plex Sans Arabic. Page titles `text-[1.75rem] font-semibold`; card titles `text-lg font-semibold`; body `text-[15px]`; meta `text-[13px]`. No letter-spacing on Arabic (handled globally).
- **One memorable thing:** the citrus icon tile beside page and card titles, and the citrus underline on the active nav link. Keep everything else quiet: no gradients, no decorative shadows, no all-caps labels.

## Page anatomy (`<x-app-layout>`)

```blade
<x-slot name="header">
    <x-page-header :title="__('Plans')" icon="layers" :back="route('…')" :back-label="__('…')">
        {{ subtitle line, e.g. a count }}
        <x-slot name="actions">
            <a href="…" class="ui-button"><x-icon name="plus" class="h-[18px] w-[18px]" />{{ __('Add plan') }}</a>
        </x-slot>
    </x-page-header>
</x-slot>

<div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
    <x-card :title="__('…')" icon="…" id="…-heading">…</x-card>
</div>
```

- `back` and `backLabel` are optional: use them on detail, create and edit pages, pointing to the list.
- Keep the existing `aria-labelledby` and heading ids that tests rely on (for example `subscriptions-heading`, `payments-heading`). With `<x-card id="payments-heading">` the `<section>` gets `aria-labelledby="payments-heading"` and the `<h2>` gets the id.

## Components (in `resources/views/components`)

| Component | Use |
|---|---|
| `<x-icon name="…" class="h-5 w-5" />` | Lucide line icons, inline SVG. Names: dashboard, users, user, user-plus, user-check, user-x, briefcase, shield, layers, calendar, calendar-check, calendar-x, calendar-clock, clock, hourglass, timer, snowflake, sun, refresh, history, wallet, banknote, credit-card, receipt, coins, trending-up, plus, pencil, trash, archive, restore, undo, ban, power, search, filter, list, eye, chevron-down, chevron-start, chevron-end, arrow-back, check, circle-check, circle-x, circle-dot, x, alert, info, log-in, log-out, languages, phone, mail, note, inbox, lock, image, save, menu, sparkles. Direction icons flip in RTL automatically. |
| `<x-status-badge :status="$enumOrBool" />` | SubscriptionStatus, PaymentStatus, FreezeStatus, or a bool (active/inactive): tone, icon and label. |
| `<span class="ui-badge ui-badge-{leaf|citrus|sky|ice|stone|rose}">` | A custom badge (with an `<x-icon class="h-3.5 w-3.5">`). |
| `<x-page-header>` | See above. |
| `<x-card title icon id flush>` | A white section. `flush` removes the padding for edge-to-edge tables. `<x-slot name="actions">` goes in the header end. |
| `<x-empty-state icon title text>` | An empty list. Put a call to action (button) in the slot. |
| `<x-user-avatar :user />` | Staff photo or initial. |

## CSS classes

- **Buttons:**
  - `ui-button` (primary pine), `ui-button-quiet` (outline), `ui-button-danger` (red outline), `ui-button-danger-solid` (the confirm dialog's red button).
  - Add `ui-button-sm` for compact buttons.
  - Put an `<x-icon>` first, with `h-[18px] w-[18px]` (`h-4 w-4` in small buttons).
- **Icon-only buttons:** `ui-icon-button` (with `ui-icon-button-danger`). **Always** add `title="…"` and an sr-only label that includes the record's name.
- **Forms:** `ui-label`, `ui-input`, `ui-select`, `ui-textarea`, `ui-link`. A leading icon inside an input goes absolutely at `start-3`, with `ps-10` on the input.
- **Tables:** `<table class="ui-table">` inside `<div class="relative overflow-x-auto">`. No per-cell padding classes, because `.ui-table th/td` handles it. Right-align actions with `text-end`.
- **Panels:** `ui-card`.
- **Details:** `ui-meta-label` (icon + label) above a value.

## Confirm dialogs (SweetAlert2): never `onsubmit="return confirm(…)"`

```blade
<form method="POST" action="{{ route('plans.destroy', $plan) }}" data-confirm="{{ __('Delete this plan?') }}" data-confirm-text="{{ __('…optional second line…') }}" data-confirm-button="{{ __('Delete') }}" data-confirm-tone="danger">
```

- Keep `action="…"` immediately followed by `data-confirm="…"`: tests assert that order.
- `data-confirm-tone="danger"` gives a red button and a warning icon. Use it for delete, void, cancel and deactivate. Leave it out for restore, activate and renew.
- Reuse the existing translated question strings.

## Toasts

`session('success')` and validation errors become toasts automatically (layout + `resources/js/ui.js`). **Don't** add success banners to pages. In-page inline errors (`<x-input-error>`) stay next to their fields.

## Rules that must not break

- Keep every form's `action`, `method`, `@csrf`, `@method`, field `name`s, ids, `aria-*` attributes, error bags, `@can` checks and translated strings. A restyle changes markup and classes, **never behavior**.
- Every new string uses `__()` and needs an Arabic entry in `lang/ar.json`.
- Amounts, dates and phones sit inside `<span dir="ltr">` (GOTCHA-003), with ILS next to every amount.
- One `@php … @endphp` block per view, never an inline `@php(...)` before a block, and never the text `@php` in a Blade comment (GOTCHA-005).
- Use logical properties only (`ms-`, `me-`, `ps-`, `pe-`, `start-`, `end-`, `text-start`, `text-end`). Pages are responsive down to 375 px with no horizontal page scroll; tables scroll inside their card.
