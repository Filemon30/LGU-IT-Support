---
name: frontend-ui-ux
description: Design and implement professional, responsive, accessible UI in this Laravel project using its existing stack — Tailwind CSS v4, Tabler icons, Blade components, plain JS, Livewire. Use for dashboards, tables, forms, modals, navigation, or any visual change.
---

# Frontend UI/UX Development

## Purpose

Act as a senior UI/UX engineer inside this project's existing design system: improve or build
pages that look consistent, respond across screen sizes, and keep all backend integrations
working.

## When to Use

- Creating or restyling dashboards, tables, forms, modals, cards, navigation, or layouts.
- Adding interactive behavior to a page.
- "Make this page look better / professional / responsive" requests.

## Project Inspection

1. **Design tokens**: `resources/css/app.css` uses Tailwind v4 CSS-first config —
   `@import 'tailwindcss'`, `@theme` (custom `--font-sans: 'Instrument Sans'`), `@source`
   directives. There is **no** `tailwind.config.js`.
2. **Brand cues** (preserve unless redesign is requested): navy `#071f45` / hover `#0a2d5e`
   primary buttons, `bg-[#fafafa]` page background, rounded-md dark action buttons, subtle
   borders (`border-gray-100`), green/red status badges built as inline pill spans with
   `rgba(...)` tints.
3. **Icons**: Tabler — HTML usage `<i class="ti ti-eye"></i>` (webfont via
   `@tabler/icons-webfont` and the `secondnetwork/blade-tabler-icons` Blade package); npm
   `@tabler/icons` also installed. Prefer `ti ti-*` classes; do not add another icon set.
4. **Components**: reuse `app/View/Components` + `resources/views/components` (`x-card`,
   `x-button`, `x-badge`, `x-modal_form`, `x-table`, `x-input`, `x-dropdown`, ...).
5. **Page JS**: each feature has plain JavaScript in `public/assets/js/` (`barangay.js`,
   `staff.js`, `services.js`, `office.js`, `modal.js`, `landing.js`, `auth.js`, `track.js`,
   `submit.js`, `app.js`). Read the page's script before changing markup — it binds to
   `id`, `data-modal-open`, `data-id`, `data-name`, fetch endpoints, and toast/modal
   containers.
6. **Vite inputs**: `vite.config.js` compiles `resources/css/app.css`, `resources/js/app.js`,
   and `public/assets/css/{landing,login,track_submit}.css`. New CSS must be wired there or
   placed in an existing entry.
7. **Livewire**: dashboard charts (`weekly-ticket-request`,
   `components/⚡monthly-ticket-request`) are Livewire inline components — preserve their
   `wire:`/script hooks when touching the dashboard.

## Implementation Workflow

1. Open the target page's Blade, its layout (`layouts/app.blade.php`), and its JS file in
   full before editing.
2. Decide the smallest path: extend an existing component/layout rather than a new one.
3. Build markup with Tailwind utilities matching the existing palette and spacing rhythm;
   reuse the existing badge/button patterns for status and actions.
4. Wire loading, success, validation, empty, and error states to the existing JSON contract
   (`success`, `message`, `errors`, `html`, `count`).
5. Check responsive behavior: sidebar collapse (`#app-sidebar`), table overflow, form stacking
   at mobile/tablet/desktop widths.
6. Verify with `npm run build` (catches Tailwind/Vite errors) and `composer test`; visually
   inspect if a dev server is available.

## Coding Rules

- Preserve colors, typography, spacing, and branding by default; a redesign must be an
  explicit request.
- Do not add Bootstrap, jQuery, Alpine-by-hand, React/Vue, or a new CSS library — none are in
  use (Livewire bundles its own reactive layer).
- Avoid gratuitous gradients, heavy shadows, and looping animations; keep motion subtle and
  purposeful.
- Accessible markup: label `<input>`s, `title`/`aria-label` on icon-only buttons (existing
  buttons use `title="..."`), sufficient contrast, visible focus.
- Keep `@csrf` forms and `session('success')` / `$errors` display blocks working.
- Match existing class-name style: multi-line classes on Blade tags are acceptable here.

## Security Considerations

- Escaping per `blade-development`; never inject user content via `{!! !!}`.
- No `innerHTML` of untrusted data in `public/assets/js/*.js` — use `textContent` or the
  server-rendered, escaped HTML the API already returns.

## Testing and Verification

- `npm run build` must succeed after CSS/JS changes; `composer test` for rendered pages.
- Manually confirm modals open/close, forms submit, search/filter endpoints return rows, and
  empty states display.

## Common Mistakes

- Editing markup without reading the paired JS file and breaking `data-*` bindings.
- Adding a Tailwind class that v4 won't generate (verify with `npm run build`).
- Introducing a second styling system (inline `<style>`, Bootstrap) next to Tailwind.
- Redesigning colors/spacing when only functionality was requested.
