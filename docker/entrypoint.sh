#!/usr/bin/env bash
set -e

# Railway injects $PORT; render the nginx config to listen on it.
export PORT="${PORT:-8080}"
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/sites-available/default

cd /var/www/html

# Ensure an app key exists (prefer setting APP_KEY in the Railway dashboard).
if [ -z "${APP_KEY}" ]; then
    echo "WARNING: APP_KEY not set — generating an ephemeral one (sessions reset on redeploy)."
    php artisan key:generate --force || true
fi

php artisan storage:link || true

# Central schema. Tenant DBs are created/migrated on demand by stancl/tenancy.
php artisan migrate --force || true

# Optional: seed the throwaway demo tenant (idempotent). Set SEED_DEMO=true.
if [ "${SEED_DEMO}" = "true" ]; then
    echo "Seeding demo data..."
    php artisan db:seed --class=DemoDataSeeder --force || true
fi

exec supervisord -c /etc/supervisor/conf.d/app.conf
