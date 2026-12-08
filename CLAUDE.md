# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Space Management System — a Laravel web application. The repository currently appears to be an early Laravel scaffold; do not assume business features or workflows that are not implemented or explicitly requested.

## Stack

- PHP `^8.3`, Laravel `^13.17`
- PostgreSQL database
- JavaScript (ES modules), Vite `^8`
- Tailwind CSS `^4`
- PHPUnit `^12.5`
- Frontend entry points: `resources/css/app.css`, `resources/js/app.js`

## Project Structure

- `app/` — application code
- `routes/` — route definitions (`routes/web.php`)
- `resources/` — views, CSS and JavaScript
- `database/` — migrations, factories and seeders
- `tests/` — automated tests
- `public/` — public assets

Check the existing files before deciding where new code belongs.

## Development Commands

- Install PHP dependencies: `composer install`
- Install JS dependencies: `npm install`
- Run locally: `composer run dev`
- Build frontend: `npm run build`
- Run tests: `php artisan test`
- Format PHP: `vendor/bin/pint`

## Working Rules

1. Before changing code, inspect the relevant routes, controllers, models, migrations, views, tests and configuration.
2. Follow Laravel conventions and the patterns already used in this repository. Keep changes small and focused.
3. Do not add packages, tables, columns, routes or features unless the task requires them. Never invent business rules; ask when requirements are unclear.
4. For database changes, create migrations and update related models/factories/seeders/tests as appropriate. Never edit old migrations that may already have run.
5. Validate all incoming data. Use Form Requests when validation is substantial; enforce authorization for protected actions.
6. Keep secrets in `.env`; never commit credentials or expose sensitive data.
7. For UI work, reuse the existing Blade/CSS/JS structure and Tailwind utilities. Keep layouts responsive and accessible.
8. Add or update tests for changed behavior. Run relevant tests and `npm run build` when frontend assets change.
9. Do not overwrite user changes or perform destructive commands without explicit approval.
10. At completion, summarize what changed, list commands/tests run, and clearly mention anything not verified.
