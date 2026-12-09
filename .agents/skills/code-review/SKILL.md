---
name: code-review
description: Review changes or files in this project for correctness, security, regressions, maintainability, and performance, prioritized by severity with concrete file references. Use when asked to review a diff, PR, or specific code.
---

# Code Review

## Purpose

Produce actionable, prioritized findings on code changes — separating confirmed bugs from
potential risks — without unrelated stylistic rewriting.

## When to Use

- Reviewing a diff/branch/PR, recently changed files, or a specific file on request.
- Before merging or reporting a feature as complete.

## Project Inspection

1. Establish scope: `git status` and `git diff` (or the provided diff). Never review without
   knowing exactly what changed; include untracked new files.
2. Re-confirm project facts from `AGENTS.md` and, where relevant, load
   `laravel-development`, `backend-development`, `authentication-security`, or
   `database-management` for domain rules.
3. For each changed file, read its surrounding context (the full controller/route/view, not
   just the hunk) and its consumers (JS, tests).

## Review Checklist (ordered by severity)

**Critical — confirmed defects**
- Missing/incorrect server-side validation or authorization (route outside `session.auth`/
  `admin` group; action not checking role where siblings do).
- SQL injection (string-concatenated SQL), XSS (`{!! !!}` on user data, unescaped `e()`
  omission in server-built HTML rows).
- Data loss/corruption risk: writes outside `DB::transaction()` where invariants span
  multiple tables; hard deletes of referenced rows; missing existence re-checks.
- Broken contract: response keys (`success`, `message`, `errors`, `html`, `count`) the page
  JS doesn't expect; renamed route names/session keys.

**High — likely bugs**
- Missing `@csrf`, wrong HTTP verb vs the consuming JS, wrong middleware (`admin` vs
  `not.admin` vs none).
- N+1 queries introduced in loops; unbounded `->get()` on growing tables.
- MySQL-only SQL that breaks SQLite tests (or vice versa).
- Missing validation of IDs (`exists:`) → 500 instead of 404/422.
- Ignored errors: empty `catch`, swallowed exceptions, `return null` where callers assume a
  model.

**Medium — correctness/robustness**
- Race conditions on ref-num/counter generation; duplicate submissions not prevented.
- Missing audit/notification calls (`logTransaction`, `notifyAllAdmins`) compared with
  sibling admin features.
- Inconsistent status strings (`Active`/`Disabled`, `Unread`) or cast/date handling.
- Missing empty/loading/error states in the UI path.

**Low — maintainability**
- Duplicated logic that a trait/component already provides; dead code; unclear naming.
- Performance smells (per-row queries, unindexed filters) worth noting but not blocking.

## Output Format

1. **Summary**: 2–3 sentences — what the change does and overall risk.
2. **Findings**, grouped by severity, each as:
   `severity · file:line — issue` + *why it matters* (the user-visible behavior) +
   *suggested fix* (concrete, minimal).
3. **Open questions / assumptions** you could not verify (e.g. no test run possible).
4. **What looked good** (brief, only if genuine).

## Rules

- Confirmed bugs vs potential risks must be labeled distinctly.
- No unrelated reformatting or style-only suggestions; `vendor/bin/pint` owns style.
- Never approve your own untested claim — if you could not run tests, state that.
- Do not modify files during a review unless explicitly asked to fix findings.

## Testing and Verification

- If asked to verify: run `composer test` and report actual results alongside findings.

## Common Mistakes

- Reviewing only the diff hunk and missing an out-of-diff consumer (JS/test) it breaks.
- Inflating severity (everything "critical") or burying a real auth hole in nitpicks.
- Suggesting refactors the project deliberately doesn't use (Form Requests, Policies,
  API Resources) instead of its established patterns.
