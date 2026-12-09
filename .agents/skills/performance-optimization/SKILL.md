---
name: performance-optimization
description: Find and fix real performance bottlenecks in this project — N+1 queries, caching, eager loading, pagination, asset loading, and queue usage — without breaking correctness. Use when a page or query is slow or asked to optimize.
---

# Performance Optimization

## Purpose

Improve measured or credibly-inferred performance while preserving correctness, security, and
existing behavior — no premature or speculative optimization.

## When to Use

- A page, search, or dashboard is slow; large lists are laggy; assets are heavy.
- Explicit requests to optimize queries, rendering, or asset loading.

## Project Inspection

1. **Locate the hot path first**: identify the route, controller action, and query behind the
   reported slowness (`routes/web.php` → controller). Never optimize blind.
2. **Query patterns to inspect** (house code leans on these):
   - Eloquent loops in Blade or PHP building HTML rows — check for relations loaded per row
     (N+1): `->with([...])` or `loadMissing(...)` where models are iterated.
   - Unbounded `->get()` in `search`/`filter` endpoints — existing list endpoints return full
     filtered sets; consider chunking/pagination only where the table genuinely grows large
     and the consuming JS can handle it (keep the `['success','html','count']` shape).
   - Raw SQL helpers (`SUBSTRING_INDEX`, `CAST ... AS UNSIGNED`) in `orderByRaw` for ref-num
     sorting — not sargable; if ref-num ordering is slow at scale, consider a generated
     numeric column (schema change requires approval).
   - `whereIn`/`where` on high-frequency columns — check indexes in
     `database/migrations/` (framework tables already indexed).
3. **Known cost centers**: `admin.tickets.poll` (dashboard polling), notification unread
   counts, `notifyAllAdmins` (per-admin inserts), broadcast events (`ShouldBroadcastNow`
   runs inline), search endpoints called on keystroke (check JS debounce in
   `public/assets/js/*.js`).
4. **Assets**: `vite.config.js` inputs (`resources/css/app.css` includes Tabler webfont,
   `public/assets/css/*`); `layouts/app.blade.php` loads both Vite and
   `asset('assets/js/app.js')`. Look for duplicate script loading or render-blocking work.
5. **Caching**: `CACHE_STORE=database` — `Cache::remember` is available for expensive,
   rarely-changing reads (reference data: barangays, offices, divisions, categories, role
   lists) with a short TTL and a clear invalidation point on write.

## Implementation Workflow

1. Establish a baseline: state what is slow and, when possible, measure (timed queries via
   `DB::listen`/`php artisan tinker`, page timing, `php artisan pail` logs).
2. Identify the dominant cost (query count? row count? asset weight? blocking work?).
3. Apply the smallest fix: eager load → paginate/filter → index → cache → queue.
4. Re-measure and compare against the baseline.
5. Verify correctness unchanged: `composer test` (full suite) plus the touched page's
   Feature test.

## Coding Rules

- Eager-load (`with()`) any relation used inside a loop or Blade partial.
- Paginate or filter server-side before rendering; keep response keys stable.
- Cache only immutable-per-session reference data; invalidate on the mutation path that
  changes it (`forget`/`forgetMany` next to `update`/`create`).
- Move long-running work (bulk notifications, report generation, external calls) to queued
  jobs only when it is actually long-running — `QUEUE_CONNECTION=database` and the `jobs`
  table are configured, but no `app/Jobs` classes exist yet; introduce one only with
  justification.
- Debounce client-side polling/search in JS rather than rate-limiting the server into
  uselessness.

## Security Considerations

- Never bypass authorization or validation for speed (e.g. raw queries must keep tenant/role
  scoping).
- Cached payloads must not leak per-user data across sessions (key includes user/role where
  the data is user-specific).

## Testing and Verification

- `composer test` after every query/render change; assert identical results for the affected
  endpoint.
- Report before/after evidence (query counts, timings) only if actually measured.

## Common Mistakes

- Optimizing without evidence (changing code that wasn't the bottleneck).
- Adding `->with()` for relations not actually accessed (harmless but noise — scope it).
- Caching data that changes per request or forgetting invalidation → stale admin screens.
- Breaking the `html`/`count` contract while "streamlining" a search response.
