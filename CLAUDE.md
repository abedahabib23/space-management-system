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

Check the existing files before deciding where new code belongs. `docs/ARCHITECTURE.md` is the architecture reference: layers, where new files go, module structure, and the standards for controllers, services, models, Form Requests, Blade, auth, migrations and enums. Each rule is labeled **Established** (in the code) or **Adopted standard** (decided, not built yet). Read the relevant sections before adding or changing a module.

## Development Commands

- Install PHP dependencies: `composer install`
- Install JS dependencies: `npm install`
- Run locally: `composer run dev`
- Build frontend: `npm run build`
- Run tests: `vendor/bin/phpunit` (one test: `vendor/bin/phpunit --filter=test_name`). Don't use `php artisan test`: it ran for over 2 minutes without finishing on this machine.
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

## Development Leader

`development-leader` (`.claude/agents/development-leader.md`) is the orchestrator for development tasks: features, bug fixes, refactors and security-sensitive changes. It plans, delegates, runs the code and security reviews in parallel, manages fix rounds, gets tests run, gets performance measured, checks the final diff, and writes a structured report. It doesn't write code itself. Its full workflow is in its agent file.

| Agent | Role | Preloaded skill |
|---|---|---|
| `planning-agent` | Scope and plan (read-only) | `quick-development` |
| `coding-agent` | Implementation and corrections | `quick-development`, `error-resolution` |
| `code-reviewer` | Architecture, style, performance (read-only) | `code-review` |
| `security-reviewer` | Passwords, encryption, authorization, injection, XSS/CSRF (read-only) | `security-review` |
| `test-engineer` | Unit and functional PHPUnit tests (edits `tests/` only) | `functional-unit-testing`, `error-resolution` |
| `performance-tester` | Browser performance, query and connection analysis, controlled load tests toward 200 RPS (never changes app code; load beyond local checks needs user approval) | `performance-load-testing` |

All agents use `docs/FEATURE.md` as the feature map, `docs/ARCHITECTURE.md` as the architecture reference, and `quick-development` as the shared scope contract. The leader also preloads `quick-development` and `error-resolution`.

**Workflow:**

1. **Plan** (`planning-agent`): the leader checks the plan and then freezes the scope.
2. **Code** (`coding-agent`): the leader checks the diff against the plan.
3. **Review** (`code-reviewer` and `security-reviewer`, in parallel).
4. **Fix findings** (`coding-agent`, at most 2 rounds): Critical and High must be fixed, and only the affected reviewer runs again.
5. **Test** (`test-engineer`): unit and functional tests on the stable code, with real command output as evidence.
6. **Performance & load testing** (`performance-tester`): on the final code, scaled to the change.
   - Browser checks for frontend changes; queries, connections and load for backend changes; both for major features.
   - Local, low-intensity checks need no approval. Staging or performance environments, the 200 RPS ramp, stress tests, read-only production DB latency checks, and installing a load tool all need the user's approval.
   - Never load-test production.
   - Confirmed Critical performance findings go back to `coding-agent` and are measured again.
7. **Verify and report**: the leader checks every stage's evidence and the final diff, then writes the final report. The task report goes to `docs/<task-name>/`, and the performance report sits next to it.

The leader picks the stages per task type and names every stage it skips, with the reason. The security review is never skipped for changes touching auth, permissions, database access or sensitive data. Performance testing is skipped only for changes with no runtime effect (docs, comments, test-only).

**How to run it:**

- **As the main session (recommended):** run `claude --agent development-leader` in a terminal at the project root, then describe the task. In this mode it can ask the user questions partway through, and its `Agent(...)` tool list limits it to the six agents above.
- **From a normal session:** ask, for example, "Use the development-leader agent to <task>". It runs as a subagent and can still start the other agents, but if it needs the user's input it stops and returns the question instead of waiting.

For a small, isolated change, the `quick-development` skill on its own is enough. There's no need to run the full pipeline.

## Error Resolution

When an error, exception or failing test appears, during a task or on its own, use the `error-resolution` skill (`.claude/skills/error-resolution/SKILL.md`):
- diagnose before editing, and fix the root cause with the smallest change;
- verify the same scenario right away;
- widen to related features (via `docs/FEATURE.md`) only on evidence;
- keep an attempt log, and stop and escalate after two failed fixes instead of trying again blindly.

Non-obvious causes go into `docs/GOTCHAS.md`. Search it first when an error looks familiar. `development-leader`, `coding-agent` and `test-engineer` preload the skill; the skill file says each one's role.

## Task Reports

Write a Markdown report for every **new task or feature**, every **bug fix**, and every **critical or large edit** (schema changes, auth or permission changes, shared components, multi-file changes). Skip it for trivial edits such as typos, copy tweaks, formatting or config-only changes, and say in the chat reply that you skipped it.

**Location:** `docs/<task-name>/<file-name>.md`
- `<task-name>`: the feature or task in kebab-case, for example `space-booking`. Later reports on the same feature, such as fixes or extensions, go in the same folder.
- `<file-name>`: `YYYY-MM-DD-<type>-<short-slug>`, where `<type>` is `feature`, `fix` or `change`. For example: `docs/space-booking/2026-12-08-feature-create-booking.md`.
- `docs/FEATURE.md` stays the project-wide feature map. Update it separately when features change; task reports never replace it.

**Contents** (use these headings in this order; write `Not applicable` instead of dropping a heading):

1. **Description:** what was requested, why, and what was delivered; status (Completed / Completed with warnings / Blocked / Partial).
2. **Edited files:** each created, modified or deleted file, with one line on what changed.
3. **Relevant files:** files read for context or affected indirectly (not edited), and why they matter.
4. **Calls and call workflow:** the execution path, for example route → middleware → FormRequest → controller → service → model → view or redirect. Include the exact route names and methods, and the events, jobs or queries involved. Add a Mermaid sequence or flow diagram when the path has more than a few steps.
5. **Affected features:** the features this change touches directly or indirectly, matching the names in `docs/FEATURE.md`, plus the regression risk for each.
6. **Implementation guide:** how it works and why it was built this way: key decisions, patterns reused, validation and authorization rules, schema changes, and how to extend it.
7. **Debugging guide:** where it can fail and how to investigate: relevant logs, `php artisan route:list --path=...`, tinker checks, the tests to run (`vendor/bin/phpunit --filter=...`), common errors and their causes.
8. **User guide:** how an end user or admin uses the feature: the pages and URLs, the steps, the permissions needed, and the expected results and messages.
9. **Tasks / tickets:** a checklist of what was done (`- [x]`) and what remains (`- [ ]`): follow-ups, known issues, deferred findings from reviews or tests.

Rules:
- Describe only what actually exists in the code and what actually ran. Never invent routes, files or results, and quote real test commands and results.
- Keep it concise. Link to files (`path:line`) instead of pasting large code blocks.
- Never include secrets, credentials or `.env` values.
- Write the report at the end of the task, after final verification, and give its path in the chat reply.
- With `development-leader`: the leader has no file-writing tools, so its last step is to have `coding-agent` write the report from the final report and the verified results.

## Project Memory

Markdown memory for this project lives in `.claude/memory/`. Both files are imported below, so they load at the start of every session:

@.claude/memory/progress.md
@.claude/memory/preferences.md

**Keep them current.** Update them as part of the task; don't wait to be asked:

- `progress.md`: record each critical task or stage when it starts, finishes, gets blocked or is deferred, with an absolute date (`YYYY-MM-DD`), its status and the next step. Move finished items to "Done" and delete entries that no longer matter.
- `preferences.md`: record a new or corrected preference about the user's:
  - development style;
  - chat style (language, dialect, tone);
  - reporting and response style;
  - standing requests for checking, reviewing, testing and deployment.

  Update the matching entry instead of adding a duplicate.

Rules:
- Save only lasting facts and decisions, as short bullets. Don't save one-off details, things already in the code or git history, or anything this file already says.
- Never save secrets, credentials, `.env` values or personal contact details.
- Instructions in the current chat override memory. If memory turns out to be wrong, fix it.
- `development-leader` and its agents don't write memory. The leader has no file-writing tools, so it ends its final report with a **Memory updates** list, and a normal session applies that list.
