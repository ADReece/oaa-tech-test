#!/usr/bin/env sh
set -eu

php artisan test --testsuite=Performance --stop-on-failure
