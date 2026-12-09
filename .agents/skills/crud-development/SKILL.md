---
name: crud-development
description: Build complete Create, Read, Update, Delete features in this project — admin management pages with store/search/update routes, recycle bins, and AJAX-rendered tables. Use when adding or extending any entity's CRUD lifecycle.
---

# CRUD Development

## Purpose

Deliver complete, safe CRUD for an entity by extending this project's established admin
pattern instead of inventing a new one.

## When to Use

- Adding a new managed entity (like Barangay/Office/Division/Services/Staff) or extending an
  existing one's lifecycle (create, list, search, edit, archive/restore, delete).

## Project Inspection

1. **Study the canonical implementations first** — read one in full:
   - `BarangayController` (simplest: store/search/update + `generateRefNum`).
   - `ServicesController` (categories, nested issues, recycle bin + restore).
   - `StaffController` (multi-step creation, archive/unarchive, password/status updates).
   Corresponding routes are under the `admin.` group in `routes/web.php`; page-rendering
   actions live in `PageController`; the page's JS is `public/assets/js/<feature>.js`; the
   view is `resources/views/admin/<feature>/index.blade.php`.
2. Note the route pattern: `GET` page, `POST` store, `POST` search, `POST` update (not
   `PUT/PATCH/DELETE`), `POST .../recycle-bin`, `POST .../restore` — keep verbs and names
   consistent with the sibling feature.
3. Check the model: `$primaryKey`, `*_ref_num` generation, status strings, soft-delete or
   archive columns, and relationships (see `database-management`).
4. Check validation rules and custom messages of the sibling; check the JS for the exact
   fetch URLs and JSON keys it expects.
5. Review existing Feature tests (`tests/Feature/Admin/*ControllerTest.php`) for the helper
   style (`actingAsAdmin()` seeding the session).

## Implementation Workflow

1. **Routes**: add named routes inside the `admin.` group next to siblings.
2. **Create (store)**: validate with unique rule + custom message → `DB::transaction()` →
   generate `*_ref_num` → `create(...)` → `logTransaction(...)` → `notifyAllAdmins(...)` →
   JSON `['success'=>true,'message'=>...,'entity'=>[...]]` or redirect with
   `->with('success', ...)` for `expectsJson()` split.
3. **Read (list/search)**: page GET renders Blade; `search` POST accepts
   `search`/`status` filters and returns `['success','html','count']` with `e()`-escaped
   rows, action buttons carrying `data-id`/`data-name`/`data-*` for the JS modals, and the
   `colspan` empty row ("No X found.").
4. **Update**: validate `exists:` on the ID + uniqueness excluding self → `findOrFail` →
   `update(...)` → `logTransaction` with old/new values → same dual response.
5. **Delete**: prefer the project's archive/recycle-bin convention (soft delete + `restore`
   route + `recycle_bin` page) when the sibling feature has one; hard delete only where the
   entity already hard-deletes. Check dependent records first — never orphan foreign keys.
6. **Frontend**: wire `public/assets/js/<feature>.js` (modal open/save, search debounce,
   toast/success modal) and the Blade page; keep `id`/`data-modal-open` bindings intact.
7. **Verify**: Feature tests for create/search/update/delete + validation + unauthorized, then
   `composer test`.

## Coding Rules

- Extend existing controllers/views/JS rather than creating parallel ones.
- Server-side validation on every field; hidden/JS validation is cosmetic.
- Authorization: everything admin-only inside the `admin.` middleware group.
- Handle duplicate submissions: unique rules + transaction-scoped existence checks.
- Invalid identifiers → 404 (`findOrFail`) or 422 JSON — never a fatal error.
- Feedback: `success` flash or JSON `message` on every mutation; `errors` map on failure.
- Preserve search/sort/filter/pagination behavior of the list page when touching it.

## Security Considerations

- Escape every interpolated value in server-built HTML rows (`e()`).
- Never expose other entities' secrets in list/detail payloads.
- Confirm `status`/role fields accept only whitelisted values (`in:Active,Disabled` style).

## Testing and Verification

- Cover: create OK, duplicate rejected, update OK, delete/archive + restore, empty search,
  non-admin blocked (401/redirect). Run `composer test`.

## Common Mistakes

- New feature using `PUT/DELETE` verbs when the JS and siblings expect `POST`.
- Forgetting the `admin` middleware or `not.admin` placement.
- Returning `html` rows without `e()` escaping, or with the wrong `colspan` on empty state.
- Deleting records that other rows reference instead of archiving.
