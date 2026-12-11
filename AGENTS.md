# AGENTS.md

Project-wide rules for AI coding agents working in this Laravel repository.
Detailed workflows live in `.agents/skills/*/SKILL.md`.

## Project Facts (verify before relying on these)

- Laravel `^12` (v12.66.x), PHP `^8.2`, PHPUnit `^11.5` (classic PHPUnit classes, not Pest).
- MySQL in development (`DB_CONNECTION=mysql`), SQLite `:memory:` for tests (`phpunit.xml`).
- Blade + Tailwind CSS v4 (CSS-first, no `tailwind.config.js`), Tabler icons, plain JavaScript
  in `public/assets/js/`, Livewire 4 inline components, Laravel Reverb for broadcasting.
- Custom session-based authentication (no Breeze/Fortify/Jetstream). No Form Request classes,
  no Policies, no `routes/api.php` — JSON endpoints are defined in `routes/web.php`.

## Rules

1. **Inspect before modifying.** Read the affected routes, controllers, models, views, JS, and
   tests first. Never assume structure from filenames alone.
2. **Read instructions first.** Check this file, `README.md`, and load the relevant skill from
   `.agents/skills/` when the coding agent supports skills.
3. **Confirm versions.** Derive Laravel/PHP versions from `composer.json`/`composer.lock`, not
   from memory or the newest documentation.
4. **Follow existing conventions.** Match the current architecture, naming, validation style,
   response formats, and frontend stack. Do not introduce a new framework, package, or pattern
   without explicit justification.
5. **Preserve behavior.** Keep route names, response shapes, session keys, and integrations
   stable. Never discard or overwrite unrelated uncommitted user changes.
6. **Avoid overengineering.** No new dependencies, layers, or abstractions unless the task
   requires them.
7. **Validate and authorize server-side.** All input is untrusted: validate on the server and
   enforce role/access checks independently of what the UI hides.
8. **Verify.** Run relevant tests and checks (e.g. `composer test`, `vendor/bin/pint --test`)
   and report only results that were actually executed. Never invent passing test output.
9. **No destructive operations.** Never run destructive migrations, drop data, force-push, or
   rewrite Git history without explicit authorization.
10. **Report.** End by summarizing changed files, what was changed, and what was (or was not)
    verified.

## Skill Map

| Task | Skill |
| --- | --- |
| Understanding the project before changes | `project-analysis` |
| Laravel features, routes, controllers, Eloquent | `laravel-development` |
| Plain PHP style, types, PSR, autoloading | `php-development` |
| Blade layouts, components, escaping | `blade-development` |
| UI/UX, Tailwind, responsive pages, JS behavior | `frontend-ui-ux` |
| Migrations, schema, queries, data integrity | `database-management` |
| Business logic, validation, authorization | `backend-development` |
| JSON endpoints, broadcasting, external HTTP | `api-development` |
| Auth, sessions, roles, OWASP concerns | `authentication-security` |
| Create/Read/Update/Delete features | `crud-development` |
| Tests, reproducing bugs, root-causing | `testing-debugging` |
| Reviewing changes for defects | `code-review` |
| N+1 queries, caching, slow pages | `performance-optimization` |
| Branching, commits, diffs, safe Git use | `git-workflow` |
| README and developer documentation | `documentation` |
