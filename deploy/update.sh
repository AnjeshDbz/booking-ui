#!/usr/bin/env bash
# Install the latest code from GitHub on the live server.
# Run from the project folder:   bash deploy/update.sh
set -euo pipefail
cd "$(dirname "$0")/.."

echo "→ Maintenance mode on"
php artisan down --retry=30 || true

echo "→ Pulling latest code"
git pull --ff-only origin main

echo "→ Installing PHP packages (production)"
composer install --no-dev --optimize-autoloader --no-interaction

echo "→ Updating the database (adds new tables/columns; never deletes data)"
php artisan migrate --force

echo "→ Rebuilding caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "→ Maintenance mode off"
php artisan up

echo "→ Security check"
php artisan app:security-check || true
echo "Done."
