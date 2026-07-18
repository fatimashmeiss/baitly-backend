#!/usr/bin/env sh
set -e

echo "Preparing Laravel directories..."

mkdir -p \
    storage/app/public/uploads/documents \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache || true

echo "Refreshing Laravel configuration..."
php artisan optimize:clear
php artisan config:cache

echo "Creating public file links..."
php artisan storage:link || true

rm -rf public/uploads
ln -s ../storage/app/public/uploads public/uploads

echo "Starting Baitly backend on port ${PORT:-10000}..."
exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}"
