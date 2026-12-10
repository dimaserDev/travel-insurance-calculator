# All PHP tooling runs inside the "app" container: no local PHP is needed.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

COMPOSE := docker compose
RUN := $(COMPOSE) run --rm --no-deps app

.PHONY: up down install test cs cs-fix stan arch check

up: ## Build and start the API on http://localhost:8000 together with Redis
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

install:
	$(RUN) composer install

test:
	$(RUN) php bin/phpunit

cs: ## Check code style without changing files
	$(RUN) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(RUN) vendor/bin/php-cs-fixer fix

stan:
	$(RUN) vendor/bin/phpstan analyse --memory-limit=512M

arch: ## Check layer dependencies (deptrac.yaml)
	$(RUN) vendor/bin/deptrac analyse --no-progress

check: cs stan arch test
