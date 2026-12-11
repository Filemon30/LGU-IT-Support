#!/bin/sh
set -e

if [ "${RUN_AUTH_MIGRATIONS:-}" = "true" ]; then
    php artisan migrate --force --no-interaction \
        --path=database/migrations/2026_12_11_000000_add_auth_actions_to_admin_transactions.php \
        --path=database/migrations/2026_12_11_000001_add_active_session_to_user_accounts.php
fi

if [ "${RUN_PERFORMANCE_MIGRATIONS:-}" = "true" ]; then
    php artisan migrate --force --no-interaction \
        --path=database/migrations/2026_12_11_000002_add_operational_query_indexes.php
fi

if [ "${APP_ENV:-}" = "production" ] && [ "${RUN_LARAVEL_OPTIMIZE:-}" = "true" ]; then
    if [ "$(id -u)" -eq 0 ]; then
        su -s /bin/sh www-data -c 'php artisan optimize --no-interaction'
    else
        php artisan optimize --no-interaction
    fi
fi

php artisan reverb:start --host=0.0.0.0 --port=8080 &
exec apache2-foreground
