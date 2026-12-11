---
name: authentication-security
description: Handle authentication, sessions, roles, and security concerns in this project — custom session auth with EnsureUserIsLoggedIn/EnsureUserIsAdmin middleware, CSRF, escaping, and OWASP-style checks. Use for any auth, permission, or security-sensitive change.
---

# Authentication and Security

## Purpose

Protect this application's custom session authentication and data paths without breaking the
established login flow, and apply OWASP/Laravel guidance to new code.

## When to Use

- Changing login/logout, middleware, roles, permissions, or route protection.
- Handling user input, file uploads, secrets, or any security-sensitive code.

## Project Inspection

1. **Auth system**: custom, session-based — no Breeze/Fortify/Jetstream/Sanctum.
   - `AuthController` (`showLoginForm`, `login`, `logout`); credentials live in
     `UserAccount` (`password_hash`, hashed with `Hash::make`), users in `User` +
     `UserInformation` + `Role`.
   - Session keys: `logged_in` (bool), `user_id`, `role` (`'admin'` or client),
     `user_name`, `staff_ref_num`. Tests seed these directly to authenticate.
2. **Middleware** (`bootstrap/app.php` aliases; implementations in `app/Http/Middleware/`):
   - `session.auth` → `EnsureUserIsLoggedIn`: mode `auth` returns the `error.401` view with
     HTTP 401 when not logged in; mode `guest` redirects logged-in users to their dashboard
     and blocks direct GET `/login` entry without a same-host referer.
   - `admin` → `EnsureUserIsAdmin`: non-admin session redirects to `dashboard`.
   - `not.admin` → `EnsureUserIsNotAdmin`: keeps admins out of client pages.
3. **Route protection map**: public (`/`, track, submit, login) vs `session.auth` group vs
   `admin.` group in `routes/web.php`; fallback 404 outside auth.
4. **CSRF**: enabled for all web routes; the token is exposed via
   `<meta name="csrf-token">` and axios sets `X-Requested-With` in
   `resources/js/bootstrap.js`.
5. **Output escaping**: Blade `{{ }}`/`e()`; server-built HTML (search endpoints) escapes
   each interpolated value with `e(...)`.
6. **Broadcasting creds**: Reverb key/host/port intentionally rendered as meta tags.

## Implementation Workflow

1. For any new route: place it in the correct middleware group before writing the action.
2. For any new action mutating data: verify session role server-side (middleware already
   covers the group; add an explicit check only for finer-grained rules).
3. Apply the input-validation pattern (`backend-development`) and escaping
   (`blade-development`) to every new surface.
4. For file upload/download: validate MIME/size/extension server-side, store outside
   predictable public paths or sanitize names, authorize per-owner access, never trust client
   paths.
5. For credentials/tokens: read from config/env, never hard-code; never log passwords, hashes,
   or full tokens.
6. Grep for callers before changing middleware behavior (e.g. changing `401` to a redirect
   would break `tests/Unit/Middleware/*Test.php` expectations).

## Coding Rules

- Never disable, weaken, or bypass security controls to make a feature work — fix the feature
  (send the CSRF token, authenticate properly).
- Keep password handling on `Hash::make`/`Hash::check`; never store or compare plaintext.
- Use Laravel's `throttle` middleware on login-adjacent or expensive endpoints when adding
  them.
- Prevent IDOR: object access must be scoped to the current session user (client lists must
  filter by the owner; admin lists rely on the `admin` middleware).
- Secrets (`.env`, `APP_KEY`, Reverb app credentials) never appear in code, docs, or
  responses beyond the established meta tags.

## Security Considerations (OWASP checklist for new code)

- **Injection**: Eloquent/query bindings only — never concatenate SQL.
- **XSS**: default escaping; `{!! !!}` only for trusted, escaped HTML.
- **CSRF**: forms carry `@csrf`; JS sends the meta token.
- **Broken access control**: middleware + server-side role checks on every route.
- **Sensitive data exposure**: generic error messages for JSON clients; no stack traces.
- **Misconfiguration**: don't change `SESSION_*`, `BCRYPT_ROUNDS`, or auth config casually.

## Testing and Verification

- Add/extend tests for: unauthenticated access (401 view), wrong role (redirect to
  `dashboard`), guest-only access (`/login` redirect), and the protected action's success
  path. Mirror `tests/Unit/Middleware/EnsureUserIsLoggedInTest.php`,
  `EnsureUserIsAdminTest.php`, and `tests/Feature/AuthControllerTest.php`.
- Run `composer test`.

## Common Mistakes

- Putting a route outside all middleware groups by accident.
- Checking `session('role')` with loose comparisons or in only some actions.
- Returning different error codes than the existing tests assert.
- "Temporarily" removing `@csrf` or a middleware alias.
