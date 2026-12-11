# Laravel performance audit

## Scope and baseline

The audit covered HTTP routes, controllers, Eloquent models, middleware, Blade layouts,
the two Livewire charts, browser scripts, the session and cache stores, Reverb, the
lockfiles, and Docker. The installed versions were Laravel 12.66.0, Livewire 4.4.2,
Reverb 1.11.1, PHP 8.2.12 for the local benchmark, and Vite 7.3.6.

The main bottleneck was rendering every matching ticket. The admin page rendered
1,600 rows as 8.5 MB of HTML. The filter endpoint returned 4.84 MB of HTML inside
JSON and lacked eager loading for office names. Reports loaded full ticket models
and requester relations before calculating summaries. CSV exports loaded the full
result before sending data. SQLite query plans showed scans for date ranges, staff
ticket feeds, and unread counts. Login spent most of its time verifying the password,
plus separate user, role, and profile queries. Public pages loaded the WebSocket
bundle, the login stylesheet loaded twice, and the login background alone was 16.8 MB.

## Measured results

The baseline and final runs used the Laravel HTTP kernel on Windows and PHP
8.2.12, with SQLite in memory, database-backed sessions and cache, and bcrypt
cost 12. Each isolated run used 1,600 generated tickets, 150 notifications,
and separate admin and staff accounts. Measurements exclude browser and network
time. Each value is the median of three to five requests after one warm-up.
Peak memory is the PHP allocation above the start of each measured request.
The report timing includes a cache hit. The CSV timing includes reading the
entire stream.

| Operation | Median before → after | SQL statements before → after | Peak PHP MiB before → after |
|---|---:|---:|---:|
| Sign in while another account is active | 530.0 → 601.3 ms | 26 → 24 | 0.07 → 0.07 |
| Reject a duplicate sign-in | 517.9 → 597.5 ms | 25 → 23 | 0.07 → 0.07 |
| Initial admin dashboard | 81.1 → 93.9 ms | 22 → 18 | 1.01 → 0.98 |
| Admin ticket list | 4,352.8 → 262.6 ms | 17 → 17 | 36.17 → 1.59 |
| Broad admin ticket filter | 946.3 → 64.6 ms | 11 → 13 | 16.09 → 0.56 |
| Common report summary | 1,093.9 → 63.5 ms | 17 → 10 | 5.31 → 0.50 |
| Full CSV export | 631.4 → 408.5 ms | 11 → 10 | 4.18 → 1.16 |
| Unread notification count | 6.0 → 8.5 ms | 5 → 5 | 0.04 → 0.05 |

The admin list dropped from 8,495,646 to 495,141 response bytes. The broad
filter dropped from 4,844,356 to 164,131 bytes. The new admin dashboard live
response measured 10.9 ms and 1,899 bytes. A protected Livewire chart refresh
measured 12.6 ms and six SQL statements. There was no pre-change measurement
for that individual Livewire request. Across the measured final requests,
aggregate SQL time per operation ranged from 0.9 ms to 20.4 ms.

The login background dropped from 16,793,975 to 369,812 bytes. The header logo
rendition is 47,882 bytes, and the larger landing logo is 460,040 bytes.
Both are derived from the original 7,479,574-byte logo.

A separate post-change concurrency check used independent PHP processes,
distinct staff accounts, an isolated SQLite file in WAL mode, database sessions,
and bcrypt cost 4 to exercise concurrent database work. Every sign-in redirected
to the staff dashboard, and every protected read returned HTTP 200.

| Concurrent workers | Protected reads | Median sign-in | Median unread-count request |
|---:|---:|---:|---:|
| 2 | 6 | 393.3 ms | 11.3 ms |
| 4 | 12 | 363.2 ms | 15.3 ms |
| 8 | 24 | 396.1 ms | 19.3 ms |

## Changes

- Admin and staff ticket pages render 50 tickets per response. Admin search,
  filters, and bulk selection cover the complete matching set. Staff search
  runs on the server with assignee scoping. The existing controls and row and
  card designs render on each page. Older search requests can be cancelled.
- Reports use indexable date ranges, smaller projections, and short-lived caches
  for common summaries. CSV downloads stream chronologically in 250-row keyset
  batches. A matching timestamp uses the ticket ID as its tie-breaker.
- Dashboard counts combine status and unassigned totals. The admin dashboard's
  live refresh sends counters and the reassignment table. The dashboard loads
  only the latest reassignment per ticket. The monthly Livewire chart groups
  tickets by month in SQL. Both charts refresh for new tickets and share cached
  aggregate results.
- Login reads its role and display name in one joined query. An unconfirmed
  sign-in reserves the account for at most 60 seconds while the browser returns
  its session cookie. Confirmed sessions retain the configured idle lifetime.
  Password verification, throttling, session ID rotation, and audit writes
  remain part of the authentication flow.
- Private Reverb channels require a valid application session. Personal notification
  subscriptions check the account ID, and the admin channel checks the role.
  Public pages skip Echo. Authenticated pages bind listeners when Echo initializes.
  Admin notification records are inserted in batches. Broadcast delivery can use a
  dedicated worker while notification records are saved synchronously.
- The existing photos and logos are served as smaller WebP renditions. Public
  templates use Vite's minified styles and defer their page scripts. Apache
  compresses text responses and caches fingerprinted Vite assets.

## Cache policy

| Data | Lifetime | Invalidation |
|---|---:|---|
| Admin dashboard totals, common reports, Livewire chart totals | 30 seconds | Ticket changes and relevant category, issue, priority, and staff information updates change the shared cache version after commit |
| Public ticket-form options | 60 seconds | Organization, category, and issue model changes invalidate the cache after commit. The cached fields are public IDs and labels |
| System display settings | 5 minutes | Save or delete invalidates the shared entry after commit. A request-local memo avoids repeat cache reads |

Authorization and authentication use the current database records. Report
caches contain shared admin report data and are read inside admin routes.

## Database indexes

Migration `2026_12_11_000002_add_operational_query_indexes.php` adds the
following indexes where an equivalent index is absent. It preserves existing rows.

| Table | Indexed columns |
|---|---|
| `tickets` | `created_at, ticket_id` |
| `tickets` | `assigned_to, created_at, ticket_id` |
| `tickets` | `ticket_status, updated_at, ticket_id` |
| `notifications` | `user_id, notification_status` |
| `notifications` | `user_id, created_at, notification_id` |
| `ticket_status_history` | `ticket_id, new_status, history_id` |
| `admin_transactions` | `created_at, admin_transaction_id` |

SQLite `EXPLAIN QUERY PLAN` switched the date range and unread count to
covering-index searches. The staff ticket query used the assignee and date index.
Use TiDB's `EXPLAIN` on the same predicates after deployment to confirm the
production optimizer's choices. [TiDB query plans](https://docs.pingcap.com/tidbcloud/explain-overview/)

## Modified files

| Area | Files |
|---|---|
| Authentication and routing | `AuthController.php`, `EnsureUserIsLoggedIn.php`, `UserAccount.php`, `routes/web.php`, `routes/channels.php`, `public/assets/js/auth.js` |
| Queries, cache, and notifications | `PageController.php`, `NotificationController.php`, `SubmitRequestController.php`, the admin `DashboardController.php`, `ReportsController.php` and `TicketController.php`, `SystemSetting.php`, `Ticket.php`, `User.php`, `AppServiceProvider.php`, `SendsNotifications.php`, the operational index migration |
| Events and queues | `app/Events/{NewTicketSubmitted,NotificationCreated,TicketAssigned,TicketCancelled,TicketSoftDeleted,TicketStatusUpdated,QueuesBroadcasts}.php`, `config/broadcasting.php`, `resources/js/{app,echo}.js` |
| Authenticated UI | Admin dashboard and reassignment partial, admin ticket list and monitor, staff ticket list and card partial, both Livewire chart Blade files, app layout, dropdown and loading modal components |
| Public UI and build assets | Login, landing, track/submit layout, 401 and 404 views, `public/assets/css/login.css`, and the three WebP assets under `public/assets/images` |
| Deployment | `Dockerfile`, `docker/apache.conf`, `docker/start.sh`, `README.md`, and this report |
| Verification | Report, ticket, staff dashboard, notification, and single-session feature tests, plus the concurrent-login fixture |

## Verification and production

The full PHPUnit suite passed with 228 tests and 1,141 assertions. It includes
pagination and bulk selection, staff search isolation, report cache invalidation,
single-session recovery, simultaneous sign-ins, private channel access, and the
broadcast queue. The production Vite build and the Laravel production cache
commands passed locally. A headless Chrome walkthrough covered sign-in,
pagination, filtering, and the ticket modal with zero runtime exceptions,
console errors, or same-origin HTTP errors. A local Reverb process delivered
a notification to a private WebSocket subscriber.

Run locally:

```sh
composer test
npm run build
```

For a production release, use the existing application key and the production
database connection. Build assets and apply the additive migration before measuring
the live routes.

```sh
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

Set `APP_ENV=production` and `APP_DEBUG=false` in production. On a Render Docker
service without Shell access, deploy the new Dockerfile with its default startup
command. Set `RUN_PERFORMANCE_MIGRATIONS=true` in the service's Environment tab
for the index migration and `RUN_LARAVEL_OPTIMIZE=true` for production
configuration, event, route, and view caches. Remove the migration flag once the
migration is recorded. Docker installs OPcache and Composer's optimized autoloader.
[Laravel production deployment](https://laravel.com/docs/12.x/deployment)

Database-backed sessions and cache work with the existing configuration.
Redis is optional when a supported Redis client and a shared Redis instance are
available. Keep `BROADCAST_QUEUE_EVENTS=false` on a web-only service. With a
dedicated worker, set `BROADCAST_QUEUE_EVENTS=true` and run the worker on the
same release and queue connection. Database queue retry time must exceed the
15-second worker timeout.

```sh
php artisan queue:work database --queue=broadcasts --tries=3 --timeout=15
php artisan queue:failed
```

[Laravel queue worker operations](https://laravel.com/docs/12.x/queues)

## Remaining limits

- Login and the initial dashboard used fewer SQL statements. Their median wall
  times increased in this sample. Password hashing remained the main login cost,
  and both login samples finished in under one second.
- Arbitrary report filters still build summaries from the selected rows.
  Substring searches and explicit cross-page bulk selections can still read
  many records. Uncommon directory searches continue to use the existing
  substring semantics.
- Reverb was tested locally. A Render cold start, TiDB network latency, and
  sustained concurrent load on the deployed service were outside this benchmark.
  Collect production p95 response times, PHP worker memory, CPU usage, and queue
  depth before sizing additional instances.
