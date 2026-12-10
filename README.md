<p align="center">
  <img src="public/favicon.svg" width="88" alt="Bayyara logo">
</p>

<h1 align="center">Bayyara · بيّارة</h1>

<p align="center">A staff-only membership and subscription system for a coworking space in Gaza.<br>
Arabic (right-to-left) by default, with English.</p>

---

## What it does

Staff manage the space's members, plans, subscriptions and payments. Members do not sign in.

| Area | What staff can do |
|---|---|
| **Dashboard** | Counts of subscribers and of subscriptions awaiting payment, active, frozen, expired and ending within 7 days, each linking to its list. Admins also see payments for a chosen date range (total, count, split by method) and the total still owed. |
| **Subscribers** | Search and filter, add and edit (in a modal window), activate/deactivate. Each subscriber has one page with contact details, subscriptions, freezes and payments. Admins can delete and restore. |
| **Plans** | Plans counted in **days** (1–3650, with optional freeze days) or in **hours** (1–12 hours, same day). Admins add, edit, activate/deactivate, delete and restore. Subscriptions keep a copy of the plan's terms. |
| **Subscriptions** | Add a day-based subscription (start date) or an hourly one (date and start time). Statuses: awaiting payment, scheduled, active, frozen, expired, cancelled. Statuses update automatically every 5 minutes. |
| **Freeze and renewal** | Freeze an active day-based subscription within the plan's limit; the end date moves by the days actually frozen. Renew in the last 7 days or after expiry, once nothing is owed. |
| **Payments** | Manual payments only (cash, bank transfer, card), full or partial, or one **collect payment** that pays the oldest debts first. A fully paid subscription activates itself. Admins void a payment with a reason. Payments are never edited or deleted. |
| **Staff** | Admins add employees, deactivate and reactivate them, delete and restore them. Everyone can set a profile photo. |

Nothing is erased for good: records are soft-deleted and the Admin can restore them.

### Roles

- **Admin:** everything, including plans, staff, cancelling subscriptions, voiding payments, deleting and restoring, and the money totals on the dashboard.
- **Employee:** day-to-day work: subscribers, subscriptions, freezes, renewals and payments.

## Tech stack

- **Back end:** Laravel 13, PHP 8.3+ (with the `bcmath` extension), PostgreSQL.
- **Front end:** Blade, Livewire 4 (modal forms), Alpine.js (bundled with Livewire), Tailwind CSS v4, Vite.
- **UI:** SweetAlert2 for confirm dialogs and toasts; Lucide icons inline.
- **Tests:** PHPUnit 12 on in-memory SQLite.

## Getting started

### Requirements

- PHP 8.3 or newer, with the `bcmath`, `pdo_pgsql` and `gd` extensions
- Composer
- Node.js 22 and npm
- PostgreSQL

### Install

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

In `.env`, set:

- the database (`DB_CONNECTION=pgsql`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`);
- `APP_URL`: the address the app runs on; photo links depend on it;
- the first Admin account: `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` (at least 8 characters).

Then:

```bash
php artisan migrate
php artisan db:seed        # creates the Admin; outside production also adds demo data
php artisan storage:link   # serves profile photos from public/storage
npm run build
```

### Run locally

```bash
composer run dev
```

Or run `php artisan serve` and `npm run dev` separately. Then sign in with the Admin account from `.env`.

### Scheduled tasks

Subscription statuses (activation, expiry, freezes) are updated by `subscriptions:update-statuses` every 5 minutes. On a server, add this cron entry:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

## Tests

```bash
vendor/bin/phpunit
```

Use `vendor/bin/phpunit`, not `php artisan test`. The suite covers every acceptance criterion in the SRS and runs on in-memory SQLite.

Format PHP with:

```bash
vendor/bin/pint
```

## Documentation

| File | Contents |
|---|---|
| [`docs/plan/SRS.md`](docs/plan/SRS.md) | Requirements and all owner decisions (D-01 to D-42) |
| [`docs/plan/ROADMAP.md`](docs/plan/ROADMAP.md), [`docs/plan/TICKETS.md`](docs/plan/TICKETS.md) | Phases and tickets |
| [`docs/FEATURE.md`](docs/FEATURE.md) | Feature map: routes, files, tables, rules |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Layers and coding standards |
| [`docs/ui/design-system.md`](docs/ui/design-system.md) | UI components, colors and patterns |
| [`docs/GOTCHAS.md`](docs/GOTCHAS.md) | Non-obvious problems and their fixes |
| `docs/<feature>/` | A report for each task: what changed, how it works, how to debug it |

## Before going live

- [ ] Run the test suite and concurrency checks against PostgreSQL (row locks aren't exercised on SQLite).
- [ ] Set up the scheduler cron, `storage:link` and `bcmath` on the server.
- [ ] Set `APP_ENV=production`, `APP_DEBUG=false` and the real `APP_URL`.
- [ ] Load test toward 200 requests per second on a staging server.
