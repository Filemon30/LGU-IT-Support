---
name: testing-debugging
description: Reproduce bugs, root-cause failures, and write/run PHPUnit tests in this project — class-based PHPUnit 11 with RefreshDatabase on SQLite in-memory. Use when fixing a defect, adding tests, or verifying changes.
---

# Testing and Debugging

## Purpose

Find the real cause of a defect, prove the fix with a test, and report only verification that
actually happened.

## When to Use

- Reproducing and fixing any bug.
- Adding regression/feature tests.
- Verifying a change before reporting it complete.

## Project Inspection

1. **Framework**: PHPUnit `^11.5`, classic class-based tests (NOT Pest). Suites: `Unit` and
   `Feature` (`phpunit.xml`); `APP_ENV=testing`, `DB_CONNECTION=sqlite`,
   `DB_DATABASE=:memory:`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`,
   `BROADCAST_CONNECTION=null`.
2. **Base class**: `Tests\TestCase` (plain Laravel base). Feature tests use
   `use RefreshDatabase;` and migrations run per test.
3. **Authentication in tests**: session-based — seed the session, not `actingAs()`:
   ```php
   $this->session([
       'logged_in' => true,
       'user_id' => $user->user_id,
       'role' => 'admin',              // or omit 'admin' for client tests
       'user_name' => '...',
       'staff_ref_num' => $user->staff_ref_num,
   ]);
   ```
   Copy the `createAdminUser()` / `actingAsAdmin()` helpers from
   `tests/Feature/Admin/BarangayControllerTest.php` (factories: `Role::factory()->admin()`,
   `UserAccount::factory()`, `UserInformation::factory()`, `User::factory()->active()`).
4. **MySQL/SQLite gap**: production code uses MySQL SQL (`SUBSTRING_INDEX`, `CAST(... AS
   UNSIGNED)`); tests register SQLite polyfills via
   `$pdo->sqliteCreateFunction('SUBSTRING_INDEX', ...)` in `setUp`. Do the same for any raw
   SQL your test path executes.
5. Existing coverage to mirror: `tests/Feature/*ControllerTest.php`,
   `tests/Feature/Admin/*ControllerTest.php`, `tests/Unit/Middleware/*Test.php`,
   `tests/Unit/Models/RelationshipTest.php`.
6. Logging: `storage/logs/laravel.log` (or `php artisan pail` from `composer dev`).

## Reproducing a Bug

1. Read the report; identify the exact route, input, and expected vs actual behavior.
2. Trace: route (`routes/web.php`) → controller action → model/query → view/JS consumer.
3. Check logs and reproduce with the narrowest input (a Feature test hitting the endpoint, or
   `php artisan tinker` for query-level issues).
4. State the root cause in one sentence **before** editing code.

## Implementation Workflow

1. Write a failing test that reproduces the bug (red).
2. Fix the cause — not the symptom; do not weaken the test or add a blanket `try/catch`.
3. Re-run the test (green), then the full suite.
4. Add a regression test for edge cases (invalid input, unauthorized role, missing record).

## Writing Tests

- Method style: `public function test_admin_can_create_barangay(): void`.
- Assert behavior, not implementation: `assertOk`/`assertStatus`, `assertJsonPath`,
  `assertJsonStructure(['success','message'])`, `assertDatabaseHas('barangays', [...])`,
  `assertSessionHas('success')`, `assertSee`/`assertDontSee`.
- Cover per endpoint: happy path, validation failure (422/`errors`), unauthorized (401 or
  redirect), missing record (404), and the duplicate/edge case relevant to the feature.
- Follow house conventions: `postJson`/`getJson` for JSON endpoints, form posts for HTML
  flows, session seeding for auth.

## Running and Reporting

- Targeted while iterating: `php artisan test --filter=Name`.
- Full verification: `composer test` (runs `config:clear` then the whole suite).
- Style: `vendor/bin/pint --test <changed files>`.
- **Never claim a test passed without having executed it.** If a command could not run
  (missing extension, environment issue), say so explicitly and report what was verified.

## Common Mistakes

- Changing or deleting an existing assertion to make a failing test pass.
- Using Pest syntax (`test('...', fn () => ...)`) — this project uses PHPUnit classes.
- `actingAs()` instead of session seeding (tests will hit the 401 view).
- Ignoring the SQLite polyfill need, producing false failures unrelated to the change.
- Reporting "all tests pass" from memory instead of actual output.
