---
name: php-development
description: Write and review plain PHP for this project — typing, PSR-4 autoloading, namespaces, exceptions, and version compatibility with the project's PHP ^8.2 requirement. Use for any PHP code change that is not purely framework-specific.
---

# PHP Development

## Purpose

Produce clean, type-aware, PSR-compliant PHP that stays compatible with the project's PHP
version and Composer setup.

## When to Use

- Writing or editing any file under `app/`, `database/`, `routes/`, or `tests/`.
- Reviewing PHP for correctness, types, or deprecated syntax.

## Project Inspection

1. Confirm the PHP constraint in `composer.json` (`"php": "^8.2"`) and the local CLI version
   (`php -v`). Target PHP 8.2 semantics; the runtime here is 8.2.12.
2. Check `autoload` PSR-4 mappings (`App\` → `app/`, `Tests\` → `tests/`,
   `Database\Factories\` → `database/factories/`, `Database\Seeders\` → `database/seeders/`).
3. Note existing style in the file you are editing: 4-space indent, single-quoted strings,
   `use` imports at top, class constants/properties declared after the class opening.
4. No static analyzer (PHPStan/Psalm) is installed — `vendor/bin/pint` is the available
   style tool; there is no `pint.json`, so defaults apply.

## Implementation Workflow

1. Match the file's namespace to its directory per PSR-4 (note: controller directory
   `app/Http/Controllers/admin/` maps to namespace `App\Http\Controllers\Admin` — keep this
   casing when adding files there).
2. Write the code with explicit parameter and return types on new methods; use typed
   properties where state is held.
3. Run `vendor/bin/pint --test <files>` and fix reported style issues, then run the relevant
   tests.

## Coding Rules

- PHP 8.2 only: enums, readonly properties, first-class callable syntax, and union types are
  fine; do not use features newer than 8.2 and do not use deprecated ones.
- Prefer constructor property promotion and `declare(strict_types=1)` only in new files where
  surrounding code already does so — this codebase does not use strict_types; do not add it
  file-by-file.
- Use interfaces/traits only when the project already models a similar concern
  (`App\Traits\LogsTransactions`, `App\Traits\SendsNotifications` are the house pattern for
  shared behavior).
- Throw/catch framework exceptions (`Illuminate\Validation\ValidationException`) rather than
  inventing ad-hoc error signaling; follow the existing try/catch + JSON 422 pattern.
- No `@` error suppression, no silent `catch (Throwable)` that hides failures.
- Respect Composer constraints — never edit `composer.lock` by hand or add dependencies
  without need.

## Security Considerations

- Never build SQL by string concatenation — use Eloquent/query bindings.
- Never `echo` untrusted input unescaped; never `serialize()`/`unserialize()` user data.
- Avoid `dd()`, `var_dump()`, `print_r()` in committed code.

## Testing and Verification

- `vendor/bin/pint --test <changed files>` for style.
- `composer test` for behavior.
- Both must actually run before claiming they pass.

## Common Mistakes

- Assuming PHP 8.3+/8.4 syntax (property hooks, asymmetric visibility) — incompatible here.
- Wrong namespace casing when creating files in `app/Http/Controllers/admin/`.
- Fixing style across a whole legacy file instead of only the lines you touched (Pint is the
  arbiter; avoid unrelated rewrites during review).
