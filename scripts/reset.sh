#!/usr/bin/env sh
set -eu

docker compose down -v --remove-orphans
docker compose up -d mysql
docker compose run --rm product sh scripts/bootstrap.sh
docker compose up -d product
