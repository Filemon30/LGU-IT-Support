---
name: blade-development
description: Build and edit Blade layouts, components, includes, and templates in this project — its layouts, class and anonymous components, escaping rules, and partials. Use when creating or changing any .blade.php view.
---

# Blade Development

## Purpose

Change Blade templates safely: reuse the existing layout/component system, keep escaping
correct, and never break the routes, assets, or JS contracts the templates depend on.

## When to Use

- Editing or creating any `resources/views/**/*.blade.php`.
- Wiring a controller/view change that touches templates.

## Project Inspection

1. **Layouts**: `resources/views/layouts/app.blade.php` is the authenticated layout (sidebar,
   `@vite(['resources/css/app.css','resources/js/app.js'])`, `asset('assets/js/app.js')`,
   Reverb meta tags, `@yield('title')`, `@yield('head')`).
   `resources/views/layouts/track_submit.blade.php` serves the public track/submit pages.
   Check which layout each page extends before editing shared markup.
2. **Components** — two coexisting systems, both referenced as `<x-...>`:
   - Class components in `app/View/Components/*.php` (e.g. `header`, `modal_form`,
     `overview_card`, `badge`, `button`, `input`, `card`, `action_btn`) with their views in
     `resources/views/components/*.blade.php`.
   - Anonymous components with only a view file (e.g. `table.blade.php`,
     `success_modal.blade.php`, `dropdown.blade.php`, `date_picker.blade.php`,
     `weekly-ticket-request.blade.php` — the latter is a Livewire inline component).
   Before editing a component, open both its class (if any) and its view to see props.
3. **Naming**: files use snake_case and are referenced with underscores
   (`<x-modal_form>`, `<x-overview_card>`, `<x-input_white>`) — keep that convention; do not
   convert to kebab-case.
4. **Page structure**: admin pages under `resources/views/admin/**`, client pages under
   `resources/views/client*/**` (note the actual directory names), errors in
   `resources/views/error/{401,404}.blade.php`.
5. Search for usages before renaming anything: `grep -r "<x-component_name" resources/views`.

## Implementation Workflow

1. Identify the layout and components already used by the target page.
2. Reuse an existing component when its props fit; add a new component only when no existing
   one covers the need.
3. Edit with correct Blade escaping (`{{ }}` / `e()`); use `{!! !!}` only for trusted,
   already-escaped HTML (search results and flash-rendered markup).
4. Keep `@csrf`, `method` spoofing, `old()`/`$errors` handling, and `session('success')`
   blocks intact on forms.
5. Verify referenced routes (`route('...')`), asset paths, and component names actually
   exist — a typo renders a runtime exception.
6. Run `composer test` (view-related feature tests render Blade) and load the page in the
   dev server if available.

## Coding Rules

- No business logic in templates: queries and decisions belong in controllers/models; Blade
  only reads variables it was given.
- Avoid duplicating markup that a component or `@include` already provides.
- Keep conditional/empty states explicit (`$items->isEmpty()` → "No X found." row, matching
  existing tables).
- Preserve existing IDs, `data-*` attributes, `x-on:...`/Alpine-free hooks, and classes that
  `public/assets/js/*.js` binds to — the page JS selects by `id`, `data-modal-open`,
  `data-id`, etc.
- Tailwind classes are the styling mechanism; do not add inline `<style>` blocks or new CSS
  files for page styling (see `frontend-ui-ux`).

## Security Considerations

- Default to `{{ }}` escaping. `{!! !!}` on user content (ticket descriptions, names,
  comments) is an XSS bug.
- Do not render `session`/config secrets into views beyond what already exists
  (Reverb key/host/port meta tags are intentional).
- Keep `@csrf` on every form and never emit forms without it.

## Testing and Verification

- Feature tests exercise Blade rendering — run `composer test`.
- For a new component, confirm it renders in at least one existing test-covered page.

## Common Mistakes

- `<x-something>` name mismatch with the actual file (snake_case matters).
- Breaking `@section('title')`/`@yield('head')` contracts of a layout.
- Removing `id`/`data-*` hooks used by `public/assets/js/*.js`.
- Duplicating an existing component instead of reusing it.
