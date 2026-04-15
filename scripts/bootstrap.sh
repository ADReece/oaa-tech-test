#!/usr/bin/env sh
set -eu

cp .env.example .env

composer install --no-interaction --prefer-dist
php artisan key:generate --force
php artisan config:clear
php artisan migrate:fresh --seed --force
