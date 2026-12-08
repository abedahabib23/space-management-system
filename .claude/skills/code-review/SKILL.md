---
name: code-review
description: Fast, focused code review of newly implemented or modified code in this Laravel app. It covers architecture compatibility, coding style, performance (N+1, redundant queries and calls), file organization and code slop, judged against the project's own conventions. Read-only, and it reports findings in a severity table. Use when reviewing a change or diff, or when asked for a code review.
---

# Code Review

Review **only the change**: the files the task changed, plus the dependencies needed to judge them. This is a review, not an implementation: never edit, refactor or write tests.

## Before reviewing

1. Get the scope: the task objective, the changed files (`git diff`, `git diff --stat`, or the list you were given) and the feature involved. Reuse any context and findings you were handed; don't redo that analysis.
2. Read the relevant feature section of `docs/FEATURE.md` to understand the feature's boundaries and dependencies. Then read the sections of `docs/ARCHITECTURE.md` for the layers the change touches. Judge architecture against its **Established** and **Adopted standard** rules, and don't report the known inconsistencies in its §16 as new findings unless the change makes them worse.
3. Learn the local conventions: open the closest existing file of the same kind (controller, model, FormRequest, view, test) and compare the change against it. Judge against the project's patterns, not ideal ones, and never propose a new architecture.

Don't inspect the whole project, unrelated features, or files the change doesn't touch or call.

## What to check

**A. Architecture compatibility**
- Responsibilities sit in the right layer: routes, middleware, FormRequest (validation and authorization), controller (thin), service or action where the project uses them, Eloquent model.
- No business logic in controllers or views.
- Dependencies point the same direction as the existing code.
- Existing functionality is reused rather than re-implemented.
- No unnecessary abstractions: interfaces with one implementation, repositories over Eloquent, DTOs or wrappers the task doesn't need.
- Web responses follow the project's conventions (views, redirects, flash, validation errors) with correct status codes. There is no `ApiResponse` envelope, and no JSON where a Blade flow is expected.

**B. Coding style compatibility**
- Matches the project's Laravel and PSR-12 conventions. Pint is the formatting authority: check it with `vendor/bin/pint --test <files>`.
- Consistent naming, methods with a single responsibility, readable control flow.
- Appropriate use of Laravel features: `$request->validated()`, route-model binding, relationships, casts.
- Mass assignment: the `protected $fillable` property (the coding-agent model template) and the `#[Fillable]` / `#[Hidden]` attributes (as in `app/Models/User.php`) are **both accepted**. Don't report the choice between them as a style issue. Report only a model that has no protection, or a sensitive field that user input can fill.
- Error handling consistent with the surrounding code.

**C. Performance (real issues only, not micro-optimizations)**
- N+1 queries: relationships accessed in loops or Blade without `with()` / `load()`.
- Repeated or unnecessary queries for the same data. Unbounded `->get()` where it should paginate. Unnecessary eager loading or `$with`.
- Redundant HTTP or API requests. Repeated calculations inside loops. Inefficient collection pipelines over large datasets. Loading whole models where a column or count is enough. High memory use.

**D. File organization and responsibilities**
- Files are in the existing Laravel directories, with one clear responsibility per class.
- Methods are not oversized.
- No duplicated code.
- **No unrelated files were modified.** Check `git diff --stat` against the task.

**E. Unnecessary calls and code slop**
- Redundant function, helper or service calls; unnecessary object creation or wrappers.
- Unused variables and imports, dead code, duplicate logic, needless conditional branches.
- Leftover debug calls (`dd`, `dump`, `logger`), commented-out code.

Recommend removing a call only when the code shows it is redundant.

## Rules for findings

- Report only defects backed by evidence in the code. Never report a style preference as a defect unless it breaks a project convention. Never invent findings to look thorough.
- If you couldn't verify something, label it **unverified**, or leave it out.
- Keep recommendations minimal: the smallest fix that solves the problem.

## Output

| Severity | File | Location | Issue | Impact | Recommendation |
|---|---|---|---|---|---|
| Critical / High / Medium / Low | path | line or method | what is wrong | why it matters | the smallest fix |

Severity levels:
- **Critical**: a serious defect that must be fixed.
- **High**: an important correctness, architecture or performance problem.
- **Medium**: a real maintainability or implementation issue.
- **Low**: a minor improvement.

Order findings by severity. If there are none, write exactly: `No significant code review issues found.`
