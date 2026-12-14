.PHONY: help up down restart logs bash console install migrate migrate-test test test-e2e

help:
	@echo "up            start everything (backend, database, both Vite dev servers)"
	@echo "down          stop everything (add -v by hand to drop the DB volume)"
	@echo "restart       restart every container"
	@echo "logs          follow all logs"
	@echo "bash          shell in the backend container"
	@echo "console       run bin/console, e.g. make console ARGS='make:entity'"
	@echo "install       composer install + npm ci in both frontends"
	@echo "migrate       run database migrations"
	@echo "migrate-test  the same against the test database"
	@echo "test          PHPUnit, both suites"
	@echo "test-e2e      Playwright against the running dev stack"
	@echo ""
	@echo "App: http://localhost:8094   Admin: http://localhost:8094/admin/   MariaDB: localhost:3317"

up:
	docker compose up -d --build

down:
	docker compose down

restart:
	docker compose restart

logs:
	docker compose logs -f

bash:
	docker compose exec backend bash

console:
	docker compose exec backend php bin/console $(ARGS)

# --no-deps so this does not boot the database just to install packages.
install:
	docker compose exec backend composer install
	docker compose run --rm --no-deps frontend npm ci
	docker compose run --rm --no-deps frontend-admin npm ci

migrate:
	docker compose exec backend php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

# The test environment appends "_test" to the database name (dbname_suffix in doctrine.yaml), so this
# reaches a different database than the target above — which is what keeps the functional suite from
# emptying the development data. The database itself is created by docker/mariadb-init when the
# volume is first initialised.
migrate-test:
	docker compose exec backend php bin/console --env=test doctrine:migrations:migrate --no-interaction --allow-no-migration

test:
	docker compose exec backend php bin/phpunit --colors=never

# Against the dev stack, not the production image — dev proxies Vite where prod serves built assets.
# Green here does not mean the image is fine; the run in CI is the one that counts.
test-e2e:
	npm run test:e2e
