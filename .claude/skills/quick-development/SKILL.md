---
name: quick-development
description: Accelerates development by enforcing strict task scope, minimal code exploration, architecture compliance, focused testing, and prevention of unnecessary changes and over-engineering.
---

# Quick Development

**Understand only what is necessary. Modify only what is required. Test only what is relevant. Preserve everything outside the requested scope.**

Use this skill for implementing a feature, changing existing functionality, fixing a bug, or making a focused technical change. It matters most for small and medium tasks. For major architectural changes, large migrations, or an explicitly requested full-project analysis, widen the scope to match the real task instead of applying these limits artificially.

Speed never outranks correctness, security or code quality.

## 1. Start from the feature map

Before reading any source code:

1. Read `docs/FEATURE.md`.
2. Find the feature that is directly responsible for the requested behavior, and use what the map says about its responsibilities, files, routes, data and dependencies instead of rediscovering them from the code.
3. Open implementation files only for what the map doesn't cover, or where it may be out of date.
4. If there is no feature map, use targeted code exploration and mention the missing map in the report. Don't create one as part of an unrelated task.

The feature map is a starting point, not a reason to analyze the whole project or every feature it mentions.

## 2. Define the scope (brief, internal)

Before changing anything, settle on these, in proportion to the task (a few lines for a simple task, never a long planning document):

- **Objective:** exactly what must be implemented, changed or fixed.
- **Feature:** the feature directly responsible.
- **Files to change:** the files you expect to modify.
- **Files to inspect:** extra files that may need reading, and why.
- **Tests:** the existing tests that cover this, and the new ones that are truly needed.
- **Out of scope:** the features and files that must stay untouched.
- **Risks:** what the change could affect.

If the requirements are ambiguous, ask **one** focused question instead of exploring unrelated code.

## 3. Explore with minimal reads

Order: feature map → relevant feature → directly relevant implementation → the services, models, interfaces or components it really uses → existing tests for the affected behavior → **stop**.

- Each file you inspect must help you understand, implement, test or verify this task. If it doesn't, don't open it.
- Use targeted searches for exact symbols, routes or class names, not broad patterns. Read the relevant section of a large file, not the whole file.
- Never read the whole project, every module or package, unrelated features, or unrelated config and dependencies.
- Don't follow dependencies that are only hypothetical; follow one only when you have evidence for it.
- Reuse what you've already learned in this task. Don't repeat an investigation or re-read a file that hasn't changed.
- Stop exploring as soon as you have enough context. Widen the search only when new evidence demands it, and only as far as that evidence goes.

## 4. Follow the existing architecture

Before implementing, identify the feature's boundaries, the patterns and conventions already used, the correct layer for the change, which way dependencies point, and the existing services, components and utilities you can reuse.

- Put the change in the layer that already owns that responsibility. Keep separation of concerns and dependency directions as they are.
- Reuse existing logic and abstractions, and never duplicate business logic.
- Don't bypass architectural boundaries, move responsibilities between layers without a reason, add new architectural patterns for a local task, or add dependencies that aren't needed.
- Keep things backward compatible unless the user asks otherwise.

Following the architecture means working within it, not refactoring or redesigning it.

## 5. Change only what is required

**Allowed:** the requested functionality, directly related bug fixes, supporting changes the task needs, tests the change directly affects, and docs the change directly affects.

**Not allowed** unless explicitly requested or technically unavoidable:
- refactoring, renaming or reformatting unrelated code;
- changing unrelated business rules, UI components or config;
- unnecessary database or schema changes;
- new dependencies, or reorganizing directories;
- "improving" unrelated code-quality issues.

If an extra change becomes **necessary**:
1. say why;
2. name its direct dependency on the task;
3. make it as small as possible;
4. keep the original objective unchanged.

Never change code just because it could be better.

## 6. Prevent over-engineering

Before adding any new class, interface, service, utility, abstraction or dependency, ask:

1. Does the requested behavior require it?
2. Does something existing already solve this?
3. Does the current architecture already have a place for this logic?
4. Will it be worth having beyond this task?
5. Is the extra complexity worth maintaining?

If the answers don't justify it, don't add it. Prefer existing code to new code, simple solutions to abstractions, small changes to big refactors, project conventions to personal preference, and direct solutions to generalizing for hypothetical future needs.

## 7. Focused testing

Aim for **the most relevant behavior covered by the smallest meaningful set of tests.**

1. Look at the existing tests first and work out what they already cover.
2. Update or extend an existing test when that fits, instead of adding a new one.
3. Add tests only for behavior this task introduces or changes that isn't covered yet.
4. Cover:
   - the main success case;
   - the failure cases that matter;
   - important boundary conditions;
   - the existing behavior this change directly affects (regression).
5. Don't write duplicate tests, tests of unrelated features, tests of implementation details where a behavior test is enough, or near-identical variations of the same scenario.
6. Choose the test type by purpose:
   - unit tests for isolated logic;
   - functional tests for feature behavior and integration;
   - regression tests for directly affected existing behavior.
7. Follow the project's existing test conventions and framework.

**Run tests according to risk:**

| Risk | What to run |
|---|---|
| Low, a localized change | The targeted tests |
| Medium, a feature change | The relevant unit and functional tests |
| High, a shared component | Also the tests of its direct consumers, and consider broader regression tests |
| Critical, architecture or integration | The broader suites that are actually needed |

Don't run the full suite for every small task, and don't run unrelated tests without a reason. Never cut meaningful coverage just to go faster.

## 8. Prevent scope creep

Keep checking the work against the scope from step 2.

- **An unrelated issue you discover:** don't fix it and don't widen the task. Mention it briefly in the report if it matters.
- **An issue that blocks the task:** explain how it blocks it, make the smallest supporting change, and keep the original objective.

## 9. Security and reliability

A narrow scope never means skipping essential security checks. For security-sensitive changes:
- inspect the security controls directly on the change's path (validation, authorization, access control);
- keep the existing protections and never weaken them;
- follow the existing security architecture;
- run the relevant security tests;
- don't touch unrelated security infrastructure.

Make the checks proportional to the change's risk.

## 10. Working with an orchestrator or subagents

When this task is split across agents (planning, coding, code review, security review, documentation, unit tests, functional tests), the scope from step 2 is a **shared contract**:

- The planner defines the scope. The coder implements only within it.
- The code reviewer reviews the actual changes against the requested task. The security reviewer looks at the security implications of the affected components only.
- The docs agent updates only the docs the change directly affects.
- The unit-test agent adds only missing, meaningful unit tests. The functional-test agent checks the relevant feature behavior.
- Every agent uses the feature map as its main reference, stays inside the scope, and doesn't analyze the whole project or repeat another agent's investigation. Pass each agent the scope and the relevant findings so it doesn't have to rediscover them.
- Agents may run in parallel when their responsibilities are independent and they don't write to the same files.
- No agent widens the task on its own; it proposes the change with a reason instead.

## 11. Decision rules

| Situation | Action |
|---|---|
| The feature map has the information you need | Use it instead of broad exploration |
| The feature map is incomplete | Inspect only the missing relevant code |
| A file is unrelated | Don't inspect or change it |
| Existing code already solves the task | Reuse it |
| A refactoring opportunity appears | Leave it alone |
| Existing tests cover the behavior | Don't add duplicate tests |
| New behavior isn't covered | Add the smallest meaningful test |
| A shared component is affected | Check its direct consumers and the regression risk |
| The full test suite isn't needed | Don't run it |
| You find an unrelated bug | Report it, don't fix it |
| An extra change is technically required | Justify it and keep it minimal |
| A new abstraction isn't needed | Don't add it |

## 12. Verify, then report

Before finishing, check that:
- the requested behavior works;
- the architecture is respected;
- only the necessary files changed;
- no unrelated feature is affected;
- the relevant tests pass;
- no behavior changed unintentionally.

Review the diff, not your memory of it.

Then give a short report:
- **Task completed:** what was done.
- **Feature:** which feature it belongs to.
- **Files changed:** each one, with why it was needed.
- **Tests:** tests added or updated; tests run, with the commands and results.
- **Out-of-scope issues found:** if any.
- **Remaining risks:** if any.

Never report a test as passing unless it actually ran.
