<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## LGU IT Support

Laravel 12 / PHP 8.2+ IT support ticketing application using Blade, Tailwind CSS v4,
Livewire, and custom session authentication. The existing page designs are retained.

### Sign-in sessions

Each account can sign in from one browser session at a time. Tabs in that
browser share the session. A second sign-in with valid credentials is denied
while the first session is active. Signing out frees the account immediately.
If you lose access to the original browser, wait for the configured inactivity
period. For urgent staff recovery, contact an administrator to verify your
identity and reset your password. The reset revokes the previous session.

Apply the active-session migration with `php artisan migrate`. Browsers that
were signed in before this update must sign in again. Keep
`SESSION_DRIVER=database` and set `SESSION_LIFETIME` to the desired inactivity
period in minutes (120 by default). Deployments with multiple web instances
must share the application database, the session store, the application key,
and a rate-limit cache such as `CACHE_STORE=database`. Use HTTPS and
`SESSION_SECURE_COOKIE=true` in production.

### Automatic tab and browser sign-out

Authenticated pages send a lightweight heartbeat every 30 seconds and notify
the server when their last application tab is closing. The tab registry is
stored in the authenticated session, so closing one of several tabs leaves the
session active. A closure starts a short grace period; any refresh,
navigation, form post, or heartbeat from the session cancels it. When the grace
period ends without a request, the server releases the account and destroys
the session. Opening the sign-in page after a reported closure always finishes
the old session, even inside the grace period, so the user must enter
credentials again. A browser that no longer has the old session cookie can sign
in immediately. If the browser cannot deliver a closure notification (crash,
forced kill, offline), the heartbeat expiration is the fallback.

Configuration values are in seconds:

```dotenv
SESSION_EXPIRE_ON_CLOSE=true
SESSION_LIFECYCLE_ENABLED=true
SESSION_HEARTBEAT_INTERVAL=30
SESSION_HEARTBEAT_EXPIRATION=300
SESSION_TAB_STALE_AFTER=120
SESSION_CLOSE_GRACE=15
```

Keep `SESSION_EXPIRE_ON_CLOSE=true` so the session cookie is not persisted
after a full browser close. `SESSION_LIFECYCLE_ENABLED=false` disables only the
tab/heartbeat layer and leaves the normal session lifetime in effect.
`SESSION_HEARTBEAT_EXPIRATION=0` keeps the tab layer for graceful closures but
disables the inactivity fallback. Rebuild the config cache after changing these
values. Browsers throttle background timers and may restore session cookies
after a crash, so the server-side closure check and heartbeat expiry remain the
final authority.

### Updating an existing installation

1. Back up the database and keep your existing `.env` and `APP_KEY`.
2. Install the locked dependencies with `composer install` and `npm ci`.
3. Run `php artisan migrate` to apply additive schema updates. Do **not** use
   `migrate:fresh` or re-import the SQL dump over an existing database.
4. Run `npm run build`, `php artisan config:clear`, and `php artisan view:clear`.

The completion migration adds the nullable `categories.service_id` relationship,
the `system_settings` table, and additional audit enum values on MySQL. Existing
requester-name and On Hold migrations are also required. Account passwords, tickets,
and existing organization data are not reset. An incompatible legacy Laravel users
table is rejected instead of silently dropped.

### Connected workflows

- Admin and staff profiles display stored email/contact details and allow password
  changes with current-password verification and confirmation (minimum 8 characters).
- New staff must be at least 18 years old on the day they are added. The information
  step and final save both enforce this; suffix remains optional with Jr., Sr., II,
  III, IV, and V choices in the form. Contact numbers must contain exactly 11 digits
  and remain stored as VARCHAR text, preserving leading zeroes.
- Staff recycle-bin entries expire after 30 days. Remaining days are red at 10 days
  or fewer. Opening/searching the recycle bin or attempting restoration cleans up
  expired accounts and their personal/account details while retaining tickets,
  attachments, comments, knowledge-base articles, and audit history with NULL user
  references. Apply the new history migration before using this cleanup.
- Admin activity logs show paginated audit records with search, action, and date filters.
  Successful sign-ins and sign-outs appear as `User Login` and `User Logout` for admin
  and staff accounts. The auth audit migration adds both actions to existing MySQL installations.
- Staff history shows status changes for currently assigned, non-deleted tickets only.
- Admin settings persist the browser-title display name, activity-log time zone/date
  format, and new-ticket pop-up/sound controls. Stored timestamps are unchanged.
  Sounds require browser interaction, and updated preferences apply on the next page load.
- Assignments record assignment/status history, accept only active staff, and cannot
  reopen closed tickets. Public submission checks active keys, organizations, categories,
  and issue/category membership server-side.

If a page reports that `system_settings` is missing, run `php artisan migrate` against
the same database configured for the web application. Pages fall back to default
display preferences until this migration is applied; saving settings requires the table.

### Verification and development

[Performance audit and deployment guide](docs/performance.md) records the measured
changes, database indexes, cache lifetimes, and production commands.

`composer test` runs PHPUnit against SQLite in-memory, not the configured development
MySQL database. Use `npm run build` to verify frontend assets. Configure Reverb and run
`php artisan reverb:start` for live broadcasts; without Reverb, ordinary page loads and
saved ticket actions remain available. Existing seeders contain demonstration accounts:
do not run them on a populated or production database.

For unattended staff expiry cleanup, run Laravel's scheduler every minute:
`php artisan schedule:run` (cron/Task Scheduler), or keep `php artisan schedule:work`
running as a separate process. It schedules `staff:purge-expired`; that command can
also be run manually after backing up the target database. The Docker web process
does not start the scheduler. On Render Free without a separate scheduler, cleanup
occurs on recycle-bin access/search or restoration rather than while the app sleeps.

### Docker

The root `Dockerfile` builds PHP 8.3 + Apache with MySQL/SQLite extensions, installs
production Composer dependencies, and compiles Vite assets using Node 22. Apache serves
only `public/`; `.env`, database dumps, local uploads, caches, and host dependencies
are excluded from the build. The controller folder's `admin` / `Admin` casing is
normalized inside the image for Linux; local source files are unchanged.

With Docker Desktop running, build from the project root:

```powershell
docker build -t lgu-it-support .
Copy-Item .env.docker.example .env.docker
```

Edit `.env.docker` with your database credentials. `host.docker.internal` connects
to XAMPP/MySQL on the Windows host, **not** to a database inside the container.
MySQL must allow connections from Docker; use a dedicated, appropriately authorized
database user. No database is created or imported automatically.

Set `APP_KEY` to your existing application's key when using its database. For a new,
independent installation only, generate a key and copy the output into `.env.docker`:

```powershell
docker run --rm lgu-it-support php artisan key:generate --show
```

Start the app with persistent Laravel storage:

```powershell
docker run -d --name lgu-it-support -p 8000:80 --env-file .env.docker -v lgu-it-support-storage:/var/www/html/storage lgu-it-support
```

Open <http://localhost:8000>. To apply pending migrations after backing up the target
database, use Artisan inside the running container:

```powershell
docker exec --user www-data lgu-it-support php artisan migrate --force
docker logs lgu-it-support
```

For Linux hosts, add `--add-host=host.docker.internal:host-gateway` to `docker run`
when connecting to a host database. Do not mount the entire Windows checkout over
`/var/www/html`, since that hides the built dependencies/assets and Linux casing fix.
Use HTTPS and `SESSION_SECURE_COOKIE=true` when deploying beyond local HTTP.

For Render or another TLS-terminating host, set `APP_ENV=production` and `APP_URL`
to the actual public `https://` URL. Production installations with an HTTPS `APP_URL`
generate HTTPS links, form actions, and route redirects even when the host forwards
HTTP to Apache. Set `ASSET_URL` to the same public HTTPS origin if configured; do not
leave example hostnames in either value. Local HTTP development remains unchanged.

To apply the two auth migrations on a Render Docker service without Shell access,
deploy a build that includes `docker/start.sh` and clear any **Docker Command**
override so Render uses the image's startup command. In the web service's
**Environment** tab, add `RUN_AUTH_MIGRATIONS=true`, then select **Save, rebuild, and deploy**.
The startup script applies the login audit and active-session migrations to the
configured database before starting Apache. Confirm the migration results in
**Logs** and test sign-in. Remove the variable after a successful deploy.

The web image starts Reverb alongside Apache and proxies `/app` (WebSocket) and
`/apps` (server-side broadcast API) to Reverb on `127.0.0.1:8080`, so the public
HTTPS port handles real-time traffic without a second service. Configure the runtime
credentials, and point server-to-server Reverb settings at the container itself
(`REVERB_HOST=127.0.0.1`, `REVERB_PORT=8080`, `REVERB_SCHEME=http`). Supply matching
**public** Vite settings when building so browsers connect through the domain:
`--build-arg VITE_REVERB_APP_KEY=...`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, and
`VITE_REVERB_SCHEME`. Each value needs its own `--build-arg`; these are baked into the
browser bundle, so runtime environment changes alone do not update them. Never pass
database passwords, `APP_KEY`, or `REVERB_APP_SECRET` as build arguments.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
