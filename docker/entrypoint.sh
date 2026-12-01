#!/bin/sh
set -e

mkdir -p bootstrap/cache \
  storage/app/public \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  storage/framework/testing \
  storage/logs
exec 9>bootstrap/cache/setup.lock
flock 9

if [ ! -f vendor/autoload.php ]; then
    echo "==> Installing Composer dependencies"
    composer install --no-interaction --prefer-dist --no-progress --no-plugins --no-scripts
    composer install --no-interaction --prefer-dist --no-progress
fi

if [ ! -f .env ]; then
    echo "==> Creating .env"
    cp .env.example .env
fi

if ! grep -qE '^APP_KEY=base64:' .env; then
    echo "==> Generating application key"
    php artisan key:generate --ansi --force
fi

flock -u 9
exec 9>&-

exec "$@"
