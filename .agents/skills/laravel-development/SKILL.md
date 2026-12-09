---
name: laravel-development
description: Implement, refactor, and debug Laravel features in this repository — routes, controllers, models, validation, events, notifications, and views — while preserving its Laravel 12 architecture and existing conventions.
---

# Laravel Development

## Purpose

Build Laravel features the way this project already does it: route in `routes/web.php`,
controller action with inline validation, Eloquent model with explicit keys, Blade view plus
page JS, and a feature test.

## When to Use

- Adding or changing routes, controllers, models, events, traits, or middleware.
- Any server-side feature work that is not purely a UI or SQL task.

## Project Inspection

1. Confirm the installed Laravel version from `composer.lock` (`laravel/framework`), not memory.
2. Read `routes/web.php` to find the target route, its name, its middleware group
   (`session.auth`, `admin`, `not.admin`), and whether it expects HTML or JSON.
3. Read the target controller fully. Note the established patterns:
   - Inline `$request->validate([...], [custom messages])` wrapped in
     `try { } catch (ValidationException $e)` that returns a 422 JSON body when
     `$request->expectsJson()`, otherwise rethrows.
   - Mutations wrapped in `DB::transaction()`.
   - Audit logging via `$this->logTransaction(...)` (`App\Traits\LogsTransactions`) and
     alerts via `$this->notifyAllAdmins(...)` (`App\Traits\SendsNotifications`).
   - Dual response: `if ($request->expectsJson())` returns
     `['success' => bool, 'message' => ..., ...]`, else `redirect()->route(...)->with('success', ...)`.
4. Read the model for fillable/casts/relationships; check `database/factories/` for reuse.
5. Read the matching test under `tests/Feature/` before changing behavior.

## Implementation Workflow

1. Plan the change: route → controller action → model/relation → view/JS → test.
2. Add or edit the route using an existing route group and name prefix (`admin.`, `tickets.`).
   Never rename an existing route without grepping all `route('...')` callers first.
3. Implement the controller action following the validation/transaction/response patterns
   above. Keep controllers thin; shared logic goes in `app/Traits/` or a model method only if
   at least two callers need it.
4. Update the Blade view and the feature's JavaScript under `public/assets/js/` if the
   UI contract changed.
5. Add/extend the feature test (see `testing-debugging`).
6. Run `composer test` and `vendor/bin/pint --test` on touched files.

## Coding Rules

- Use dependency injection for `Request` and services; do not facades-in-everywhere refactor
  existing code.
- No Form Request classes, no Policies, no API Resources exist — do not introduce them unless
  the user asks; authorization here is middleware + session role checks.
- Keep session keys stable: `logged_in`, `user_id`, `role`, `user_name`, `staff_ref_num`.
- Preserve the `['success' => ..., 'message' => ..., 'errors' => ...]` JSON shape — page JS
  in `public/assets/js/` depends on it.
- Prefer Eloquent relationships (`$this->belongsTo(...)`) over manual joins already modeled.
- Add type declarations to new methods; match the looser style of surrounding legacy code when
  editing in place, unless asked to refactor.
- Do not add composer/npm packages that duplicate something the framework provides.

## Security Considerations

- Validate every input server-side; never trust hidden form fields, `data-*` attributes, or
  JS-side checks.
- Enforce access in middleware or at the top of the action — hiding a button is not access
  control.
- Use `e()` or `{{ }}` for any value embedded in HTML strings built in PHP (the search
  endpoints build HTML server-side).
- Do not log or return secrets (e.g. `secret_key_hash` values) beyond the established
  one-time display behavior.

## Testing and Verification

- Add a Feature test covering the happy path plus validation failure and unauthorized access.
- Run `composer test` (clears config, runs PHPUnit). Run targeted tests with
  `php artisan test --filter=Name` while iterating.
- Report only executed results.

## Common Mistakes

- Returning JSON with a different key than the JS expects (`success`, `html`, `count`).
- Forgetting the `admin`/`not.admin` middleware on a new route inside the wrong group.
- Using MySQL-only SQL in code paths exercised by SQLite tests without the polyfill used in
  existing tests (see `SUBSTRING_INDEX` in `BarangayControllerTest`).
- Renaming a session key or route name and breaking page JS.
