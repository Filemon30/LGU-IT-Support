---
name: git-workflow
description: Use Git safely in this repository — inspect status, preserve uncommitted work, keep changes focused, review diffs, and follow commit conventions. Use before modifying files, committing, branching, or merging.
---

# Git Workflow

## Purpose

Protect existing work and keep history readable: inspect before touching, commit focused
changes, and never destroy anything without explicit authorization.

## When to Use

- Before starting any multi-file change.
- When committing, branching, merging, staging, or reviewing changes.

## Project Inspection

1. Always start with `git status` (uncommitted user work must survive your change) and
   `git branch --show-current`. Recent history: `git log --oneline -5`.
2. Note the repository's conventions from recent commits (short, imperative subject lines,
   e.g. "Services & Others Added") and the current branch (`test`).
3. Check `.gitignore`: `.env`, `/vendor`, `/node_modules`, `/public/build`, `/public/hot`,
   logs, and `.phpunit.result.cache` are ignored — never force-add them.
4. Untracked paths that matter here: `.agents/skills/`, `AGENTS.md` are **meant** to be
   committed (project-level agent documentation), unlike `.env`.

## Implementation Workflow

1. **Before editing**: `git status` → if there are modified files, read them; never overwrite
   or revert them. If your change would collide, ask or work around them.
2. **While editing**: keep the change scoped to the task — no opportunistic reformatting of
   untouched files, no unrelated deletions.
3. **After editing**: `git diff` (and `git diff --stat`) to review exactly what changed;
   confirm no secrets, `vendor/`, `node_modules/`, or build output slipped in.
4. **Stage deliberately**: `git add <specific paths>` rather than `git add -A` when other
   changes exist.
5. **Commit** with a short imperative subject matching repo style; reference the affected
   feature when useful. Split unrelated concerns into separate commits.
6. Run verification (`composer test`) before committing behavior changes.

## Rules

- Never `git reset --hard`, `git checkout -- <file>` on user changes, `git clean`, force-push,
  rebase, or rewrite history without explicit authorization for that exact operation.
- Never discard, stash-drop, or overwrite uncommitted work that isn't yours.
- Don't commit generated/ignored artifacts or secrets (`.env`, logs, databases,
  `storage/*.key`).
- Don't create branches/tags/pushes unless asked; don't amend published commits.
- The database files under `database/` (e.g. `database.sqlite`) and `storage/` runtime data
  are not source — leave them alone.

## Testing and Verification

- Before a commit that changes behavior: `composer test` (and `npm run build` for CSS/JS
  changes). Report actual results.

## Common Mistakes

- `git add -A` sweeping in a user's unrelated in-progress edits.
- Committing `.env`, logs, or `public/build`.
- Rewriting history or force-pushing "to clean up" without authorization.
- Committing before noticing a broken test run.
