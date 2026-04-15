up:
	docker compose up -d

down:
	docker compose down --remove-orphans

build:
	docker compose build --no-cache

bootstrap:
	docker compose up -d mysql
	docker compose run --rm product sh scripts/bootstrap.sh

test:
	docker compose run --rm product sh scripts/test.sh

reset:
	sh scripts/reset.sh

shell:
	docker compose run --rm product sh
