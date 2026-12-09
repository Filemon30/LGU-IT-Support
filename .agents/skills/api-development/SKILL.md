---
name: api-development
description: Build and change JSON endpoints, AJAX routes, and real-time broadcasting in this project — all HTTP routes live in routes/web.php with a dual HTML/JSON response convention. Use for fetch/axios endpoints, polling, or external API integration work.
---

# API Development

## Purpose

Expose reliable JSON endpoints that follow this project's conventions: no `routes/api.php`, no
API versioning, no API Resources — just named web routes with an `expectsJson()` contract.

## When to Use

- Adding or changing an endpoint consumed by `fetch`/axios in `public/assets/js/`.
- Polling, webhook-style, or external HTTP integration work.

## Project Inspection

1. `routes/web.php` is the complete HTTP surface (public, `session.auth`, and `admin.`
   groups plus `Route::fallback`). There is **no** `routes/api.php`, Sanctum, or versioning.
2. Existing endpoint styles to imitate:
   - **Search/filter** (POST): returns `['success' => true, 'html' => '<tr>...</tr>',
     'count' => n]` with server-built, `e()`-escaped HTML rows and a `colspan` empty row.
   - **Mutation**: returns `['success' => bool, 'message' => ..., 'entity' => [...]]`
     (422 + `errors` on validation) for JSON clients, or `redirect()->route(...)->with('success', ...)`
     for form posts — chosen by `$request->expectsJson()`.
   - **Lookups** (`submit.divisions`, `submit.issues`, `submit.check_key_status`,
     `admin.tickets.poll`): small JSON payloads driving dropdowns/dashboards.
   - **Broadcasting**: `app/Events/*` implement `ShouldBroadcastNow`; connection `reverb`;
     client subscribes via Laravel Echo (`resources/js/echo.js`) using meta tags from
     `layouts/app.blade.php`.
3. Read the consuming script (`public/assets/js/<feature>.js`) for exact expected keys,
   headers (`X-Requested-With`, CSRF token from `<meta name="csrf-token">`), and error
   handling before designing a response.

## Implementation Workflow

1. Add the route to the correct group in `routes/web.php` with a `->name(...)` matching the
   feature's prefix (`admin.`, `tickets.`, `submit.`, `track.`). Use the HTTP verb the
   existing sibling uses (searches are POST).
2. Implement the controller action: validation (house pattern) → authorization →
   transaction → JSON response with `success`/`message`/data keys.
3. Return accurate status codes: 200/201 success, 422 validation, 401 via the existing
   unauthenticated view/behavior, 404 through `findOrFail`, never 200-with-failure.
4. For external APIs: centralize base URL/credentials in `config/services.php` + `.env`,
   set explicit timeouts, catch and log failures, and return a graceful JSON error. Never
   invent endpoints or fields of a third-party API that were not documented to you.
5. Document the endpoint (request fields, response sample) in code comments or the docs
   requested.
6. Verify with a Feature test using `postJson`/`getJson` asserting status **and** payload
   keys; run `composer test`.

## Coding Rules

- No API Resources/transformers unless asked — mirror the array shapes above.
- Large lists: paginate or filter server-side; do not return whole tables.
- Keep JSON endpoints inside `routes/web.php` so CSRF/session middleware applies (this is
  intentional — do not disable middleware to "make AJAX work"; send the CSRF token instead).
- Idempotency/duplicates handled per `backend-development`.

## Security Considerations

- CSRF token on every state-changing request; session auth + role middleware on every route.
- Validate and authorize server-side; IDs from the client are untrusted.
- Never expose secrets in payloads (`secret_key_hash` only under the established one-time
  pattern), never leak stack traces (`success:false` + generic message).
- Rate-limit sensitive endpoints with Laravel's throttle middleware where abuse is plausible.

## Testing and Verification

- Feature tests: unauthorized (401/redirect), validation (422 + `errors`), success keys.
- `composer test`; optionally `php artisan route:list` to confirm names/middleware.

## Common Mistakes

- Creating `routes/api.php` or removing web middleware for AJAX.
- Response key mismatches with the consuming JS.
- Returning HTML-escaped content unescaped, or unescaped content in `html`.
- Assuming JSON clients send session/CSRF automatically without the meta token.
