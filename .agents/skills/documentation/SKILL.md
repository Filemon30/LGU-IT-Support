---
name: documentation
description: Write and update this project's documentation — README setup steps, environment requirements, architecture notes, and route/API reference — accurately and without secrets. Use when asked to document or after changes that alter documented behavior.
---

# Documentation

## Purpose

Keep project documentation truthful and useful: setup that actually works, architecture
explanations that match the code, and no leaked configuration secrets.

## When to Use

- Requested to create/update README, setup guides, or architecture docs.
- After a change that alters documented behavior, routes, or configuration.

## Project Inspection

1. Read the existing docs first: `README.md` (currently the stock Laravel skeleton readme —
   project-specific setup has **not** been documented yet), `AGENTS.md` (project rules), and
   `.agents/skills/*/SKILL.md` (detailed workflows).
2. Verify every fact you document against the code:
   - Setup: `composer.json` scripts — `composer setup` (install, `.env` copy,
     `key:generate`, `migrate`, `npm install`, `npm run build`), `composer dev` (serves,
     queue listener, Pail logs, Vite), `composer test`.
   - Environment: `.env.example` (APP_*, `DB_CONNECTION` — dev MySQL vs example sqlite,
     `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`,
     `BROADCAST_CONNECTION=reverb` with Reverb keys in `config/reverb.php`/`config/broadcasting.php`).
   - Versions: Laravel `^12`, PHP `^8.2`, Tailwind v4, Livewire 4, PHPUnit 11.
   - Routes from `routes/web.php`; middleware aliases from `bootstrap/app.php`.
3. Note local dev specifics: XAMPP MySQL, project DB `lgu-it-support`, port/hostname from
   `.env`.

## Implementation Workflow

1. Decide the audience (new developer vs operator) and the single file that should hold it
   (`README.md` for setup/overview; `AGENTS.md` for agent rules; a new `docs/` file only for
   genuinely large topics).
2. Draft from verified facts; include exact commands (copy-pasteable) and expected outcomes.
3. For architecture: name the real directories (`app/Http/Controllers/admin/`,
   `resources/views/{admin,clients,...}`, `public/assets/js/`) and point to the relevant
   skill instead of duplicating its detail.
4. Re-read the diff: confirm every command, path, route name, and config key still exists
   (`php artisan route:list`, `composer.json`).
5. Keep it concise — link to skills for workflows; avoid drift-prone exhaustive inventories.

## Rules

- Documentation must reflect the **actual** implementation — never describe aspirational or
  generic Laravel behavior that this project doesn't have (no Breeze, no `routes/api.php`,
  no Policies).
- Never include secrets or sensitive values: no `APP_KEY`, DB passwords, Reverb app secrets,
  `.env` excerpts containing real credentials. Reference variable **names** only.
- Don't document ignored/ephemeral state (`storage/logs`, databases, `vendor/`) as source.
- Update related docs in the same change when behavior shifts (route renamed → doc updated).
- Preserve other authors' wording unless it's wrong.

## Verification

- Run (or carefully replay) the documented commands where the environment allows; otherwise
  mark steps as "not re-verified".
- Grep docs for `.env` values/keys to confirm no secret leakage before finishing.

## Common Mistakes

- Copying generic Laravel README instructions that contradict this project's actual scripts.
- Documenting behavior "as designed" instead of as implemented.
- Leaving stale route names/paths after a refactor.
- Pasting real keys/credentials from `.env` into a doc or example.
