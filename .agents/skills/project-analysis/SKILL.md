---
name: project-analysis
description: Inspect this Laravel repository's real architecture, versions, routes, data model, and frontend stack before modifying files. Use before any non-trivial change, when asked how the project works, or when asked to plan a feature.
---

# Project Analysis

## Purpose

Build an evidence-based understanding of this project before writing code, so changes fit the
existing architecture and do not break hidden integrations.

## When to Use

- Before any change spanning more than one file, touching routes/auth/DB, or refactoring.
- When asked "how does X work?" or "where is Y implemented?".
- Skip deep analysis for trivial, obviously-scoped edits (typo fixes, one-line changes).

## Project Inspection

Inspect in this order and record the actual values found:

1. **Versions and tooling**: `composer.json`, `composer.lock` (exact Laravel version),
   `package.json`, `vite.config.js`, `phpunit.xml`. Confirm PHP requirement, test framework
   (PHPUnit 11 class-based, not Pest), and build inputs (Vite compiles
   `resources/css/app.css`, `resources/js/app.js`, and the CSS files under `public/assets/css/`).
2. **Bootstrap and middleware**: `bootstrap/app.php` — middleware aliases are
   `session.auth` (`EnsureUserIsLoggedIn`), `admin` (`EnsureUserIsAdmin`), and
   `not.admin` (`EnsureUserIsNotAdmin`). The `session.auth` alias accepts a `guest` mode.
3. **Routes**: `routes/web.php` is the only HTTP route file (there is no `routes/api.php`).
   Note the public routes, the `session.auth` group, the `admin.` prefix group, and the
   `Route::fallback` to `PageController@notFound`.
4. **Controllers**: `app/Http/Controllers/` plus the `admin/` subfolder
   (namespace `App\Http\Controllers\Admin`). Page-rendering actions live in `PageController`;
   mutations live in resource controllers (`BarangayController`, `StaffController`, ...).
5. **Models and data**: `app/Models/`, `database/migrations/`, `database/factories/`.
   Note custom primary keys (`ticket_id`, `barangay_id`, ...), `*_ref_num` business keys,
   and soft-delete/recycle-bin conventions.
6. **Cross-cutting traits**: `app/Traits/LogsTransactions.php` (audit log) and
   `app/Traits/SendsNotifications.php` (notification rows + broadcast events).
7. **Events/broadcasting**: `app/Events/*` implement `ShouldBroadcastNow`; connection is
   Reverb (`BROADCAST_CONNECTION=reverb` in `.env`).
8. **Views and frontend**: `resources/views/` — layout `resources/views/layouts/app.blade.php`,
   class components in `app/View/Components/`, anonymous components in
   `resources/views/components/`, page JS in `public/assets/js/<feature>.js`,
   Livewire inline components (e.g. `weekly-ticket-request.blade.php`).
9. **Tests**: `tests/Feature/` and `tests/Unit/`. Read a neighboring test before writing one;
   feature tests authenticate by seeding the session array, not via `actingAs()`.
10. **Docs**: `AGENTS.md` (this project's rules), `README.md`, and any skill in
    `.agents/skills/` relevant to the task.

## Implementation Workflow

1. Identify every file that participates in the feature: route → controller → model → view/JS →
   tests.
2. Grep for route names (`route('...')`), session keys (`logged_in`, `user_id`, `role`),
   and column names to find all consumers before renaming anything.
3. Check the frontend counterpart: most admin list pages POST to a `search` endpoint from
   `public/assets/js/<feature>.js` and inject returned HTML.
4. For complex changes, write a short plan (files to touch, response shapes, test cases) and
   follow `laravel-development` or `crud-development`.
5. For simple changes, proceed without ceremony.

## Coding Rules

- Report findings as facts gathered from files, with paths — never as assumptions.
- Treat the versions in `composer.lock`/`package.json` as authoritative over memory.
- Distinguish "confirmed by inspection" from "inferred".

## Security Considerations

- Reading `.env` is allowed for local diagnosis; never print or commit its secret values.
- Note where authorization is enforced (middleware aliases + session role) when planning
  changes to routes.

## Testing and Verification

- Confirm the intended behavior has test coverage: list matching files under `tests/Feature/`
  and `tests/Unit/` before changing behavior.

## Common Mistakes

- Assuming Breeze/Fortify, Form Requests, Policies, `routes/api.php`, Pest, or
  `tailwind.config.js` exist — none of them do in this project.
- Assuming the latest Laravel docs apply; check the installed version first.
- Analyzing forever on trivial tasks — scale the inspection to the risk of the change.
