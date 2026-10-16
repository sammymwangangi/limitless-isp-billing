#!/usr/bin/env bash
set -e

cd /var/www/html
ROLE="${CONTAINER_ROLE:-app}"

if [ -z "${APP_KEY}" ]; then
    echo "ERROR: APP_KEY is not set. Generate one with: docker compose run --rm app php artisan key:generate --show" >&2
    exit 1
fi

# Bake config/routes/events from the container environment. Views compile lazily:
# view:cache fails while some pages still use the removed <x-filament::grid>.
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan filament:optimize || true

case "$ROLE" in
    worker)
        exec php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
esac

# --- web (nginx + php-fpm) ---
export PORT="${PORT:-8080}"
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/sites-available/default

php artisan storage:link || true

# Central schema, then every existing tenant DB.
php artisan migrate --force
php artisan tenants:migrate --force || echo "WARNING: tenant migrations failed; check the logs." >&2

# Optional: seed the throwaway demo tenant (idempotent). Never in real production.
if [ "${SEED_DEMO}" = "true" ]; then
    echo "Seeding demo data..."
    php artisan db:seed --class=DemoDataSeeder --force || true
fi

# Artisan above ran as root; hand the writable dirs back to php-fpm.
chown -R www-data:www-data storage bootstrap/cache

exec supervisord -c /etc/supervisor/conf.d/app.conf
