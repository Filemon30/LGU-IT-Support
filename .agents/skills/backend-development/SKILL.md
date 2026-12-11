---
name: backend-development
description: Implement reliable server-side business logic in this project — controllers, transactions, validation, authorization, notifications, jobs, and error handling — consistent with its session-auth architecture. Use for any server-side feature or bug fix.
---

# Backend Development

## Purpose

Deliver correct, secure, concurrent-safe server-side behavior that matches this project's
controller-centric architecture and its frontend contracts.

## When to Use

- Implementing or fixing server-side behavior: endpoints, workflows, rules, notifications.
- Anything involving permissions, transactions, duplicate prevention, or integrations.

## Project Inspection

1. Locate the routes involved (`routes/web.php`) and their middleware
   (`session.auth`, `admin`, `not.admin` — aliases defined in `bootstrap/app.php`).
2. Read the controllers end-to-end plus the traits they use:
   - `App\Traits\LogsTransactions` → `logTransaction(actionType, entityType, entityId,
     description?, oldValues?, newValues?)` for admin audit trails.
   - `App\Traits\SendsNotifications` → `createNotification(...)` / `notifyAllAdmins(title,
     message, excludeUserId?, targetUrl?)` for user-facing alerts (rows + broadcast).
3. Read the models touched for fillable/relationships and any status enums-in-strings
   (`ticket_status`, `key_status` = `Active`/`Disabled`, `notification_status` = `Unread`).
4. Read the JS that consumes the endpoint (`public/assets/js/<feature>.js`) to honor its
   expected response keys.
5. Read the existing Feature tests for the controller.

## Implementation Workflow

1. Define the contract: HTTP method, route name, request fields, response shape
   (HTML redirect vs `expectsJson()` payload), status codes.
2. Validate at the top of the action using the house pattern (`try { $request->validate(...) }
   catch (ValidationException $e)` → 422 JSON with `errors` when `expectsJson()`, else
   rethrow).
3. Authorize before mutating: confirm session role (`session('role')`) / route middleware
   covers the action; the UI hiding something is irrelevant.
4. Perform mutations inside `DB::transaction()` when more than one write must succeed or fail
   together; re-check existence/limits inside the transaction for concurrent-safe operations.
5. After success: `logTransaction(...)` for admin actions, `notifyAllAdmins(...)` /
   `createNotification(...)` where the existing feature does, dispatch broadcast events
   (`event(new TicketAssigned(...))`) only where the feature already does.
6. Return the established response shape; mirror messages and flash `success` text.
7. Add/extend Feature tests; run `composer test`.

## Coding Rules

- Controllers stay thin; reuse traits/model methods; add a service class only if the user
  approves (none exist today).
- Validate every input server-side, including IDs from `data-*`/hidden fields
  (`exists:table,column`).
- Prevent duplicate submissions: unique validation rules (e.g. `unique:barangays,...`),
  existence checks inside transactions, and idempotent-friendly design.
- Keep integrations and business rules (ref-num formats, status strings, notification copy)
  unchanged unless the task is to change them.
- Pagination/filter/sort follow the existing pattern (POST `search` returning
  `['success','html','count']`).
- Never echo secrets; `secret_key_hash` display follows the existing one-time behavior only.

## Security Considerations

- Authorization is server-side and independent of the UI (see `authentication-security`).
- Handle errors without leaking stack traces: `APP_DEBUG` is a local setting; return generic
  messages in JSON error paths.
- Protect files (attachments/downloads) by validating type/size and checking ownership before
  streaming.
- No secrets in code, logs, or responses; use `config()`/env only.

## Testing and Verification

- Cover success, validation failure, unauthorized role, and missing-record (404) paths.
- Run `composer test`; report actual output only.

## Common Mistakes

- Returning a shape the page JS doesn't read (check `success`/`html`/`count` keys).
- Writing outside a transaction where partial state corrupts invariants (ref-num sequences,
  counters).
- Skipping `logTransaction`/`notifyAllAdmins` for an admin mutation that should have them —
  compare with sibling controllers first.
- Forgetting `not.admin`/`admin` middleware placement on new routes.
