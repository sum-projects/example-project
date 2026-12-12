.DEFAULT_GOAL := help
.PHONY: help up up-observability compose-check down logs sh install migrate migration messaging-setup search-setup deals-reindex test-db cs cs-fix stan deptrac rector rector-fix test test-unit test-integration test-functional api-fuzz prod-check infection audit qa

MAKEFLAGS += --no-print-directory
PHP := docker compose exec php

export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

help: ## List available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-18s %s\n", $$1, $$2}'

up: ## Build and start the stack, wait until healthy
	docker compose up --detach --build --wait

# Telemetry export is off unless the stack is started here. The variable reaches the
# php service through compose.yaml.
up-observability: ## Start the stack with the observability profile and trace export on
	OTEL_SDK_DISABLED=false docker compose --profile observability up --detach --build --wait

compose-check: ## Validate the Compose definition, observability profile included
	docker compose --profile observability config --quiet

# The profile is named so that its services are stopped and removed as well.
down: ## Stop and remove the stack, observability services included
	docker compose --profile observability down --remove-orphans

logs: ## Follow the logs
	docker compose logs --follow

sh: ## Open a shell in the php container
	docker compose exec php bash

install: ## Install Composer dependencies
	docker compose exec php composer install

migrate: ## Run pending database migrations
	$(PHP) bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

# A module owns its tables, its schema and its migrations. The filter limits the
# diff to that schema (Leads -> leads, CustomerCare -> customer_care), so a pending
# change in another module never leaks into this module's migration.
MODULE_SCHEMA = $(shell echo '$(MODULE)' | sed -E 's/([a-z0-9])([A-Z])/\1_\2/g' | tr '[:upper:]' '[:lower:]')
MODULE_MIGRATIONS = src/$(MODULE)/Infrastructure/Persistence/Migrations

# Doctrine filters tables and not schemas, so it wants to create every other module's schema
# in down(). Those statements are removed, and a migration left without any is no migration.
define DROP_FOREIGN_SCHEMAS
file=$$(ls $(MODULE_MIGRATIONS)/Version*.php | tail -n 1); \
sed -i "/addSql('CREATE SCHEMA /{/'CREATE SCHEMA $(MODULE_SCHEMA)'/!d}" "$$file"; \
grep -q 'addSql(' "$$file" || { rm "$$file"; echo 'The mapping of $(MODULE) has no changes.'; exit 1; }
endef

migration: ## Generate a migration for one module from its mapping changes (MODULE=Name)
	@test -n '$(MODULE)' || { echo 'Usage: make migration MODULE=<Module>'; exit 1; }
	@test -d '$(MODULE_MIGRATIONS)' || { echo 'No migrations directory: $(MODULE_MIGRATIONS)'; exit 1; }
	$(PHP) bin/console doctrine:migrations:diff --namespace='App\$(MODULE)\Infrastructure\Persistence\Migrations' --filter-expression='~^$(MODULE_SCHEMA)\.~'
	@$(DROP_FOREIGN_SCHEMAS)
	$(PHP) vendor/bin/ecs check --no-blink --no-progress-bar --fix $(MODULE_MIGRATIONS) > /dev/null

messaging-setup: ## Declare the exchanges, queues and bindings on RabbitMQ (safe to repeat)
	$(PHP) bin/console shared:messaging:setup

search-setup: ## Create the search indexes that are missing and report the outdated ones (safe to repeat)
	$(PHP) bin/console shared:search:setup

deals-reindex: ## Rebuild the deals index from sales.deal without downtime
	$(PHP) bin/console sales:deals:reindex

# The PHP engine, not ECS's experimental Go engine, which would skip the project's own sniff.
cs: ## Check coding standard (ECS dry run)
	$(PHP) vendor/bin/ecs check --no-blink --no-progress-bar

cs-fix: ## Apply the fixable coding standard changes
	$(PHP) vendor/bin/ecs check --no-blink --no-progress-bar --fix

stan: ## Run PHPStan
	$(PHP) bin/console cache:warmup --env=dev
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

deptrac: ## Check layer and module boundaries
	$(PHP) vendor/bin/deptrac analyse --config-file=deptrac.php --no-progress --fail-on-uncovered

rector: ## Show pending Rector changes (dry run)
	$(PHP) vendor/bin/rector process --dry-run --no-progress-bar

rector-fix: ## Apply Rector changes
	$(PHP) vendor/bin/rector process --no-progress-bar

test: test-db ## Run all test suites (FILTER=name, FILE=path)
	$(PHP) vendor/bin/phpunit $(if $(FILTER),--filter '$(FILTER)') $(FILE)

test-unit: ## Run the unit suite
	$(PHP) vendor/bin/phpunit --testsuite unit

test-integration: test-db ## Run the integration suite
	$(PHP) vendor/bin/phpunit --testsuite integration

test-functional: test-db ## Run the functional suite
	$(PHP) vendor/bin/phpunit --testsuite functional

# Tests run against app_test, whose schema comes from the same migrations.
test-db:
	$(PHP) bin/console doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration --quiet

# Schemathesis generates requests from the OpenAPI description and checks every answer against it
# (ADR 0025). It shares the network of the php container, where Caddy serves localhost over HTTPS with
# its own certificate authority. A schema cannot state every rule on values (an active currency, no
# control characters), so a valid-looking request that the API refuses with a 422 is no failure.
SCHEMATHESIS_IMAGE := schemathesis/schemathesis:4.35.3
PHP_CONTAINER = $(shell docker compose ps -q php)

api-fuzz: ## Fuzz the Api channel from its OpenAPI description against the running stack
	docker run --rm --network container:$(PHP_CONTAINER) $(SCHEMATHESIS_IMAGE) run https://localhost/api/doc.json \
		--tls-verify false --checks all --exclude-checks positive_data_acceptance --max-examples 50 --no-color

# The production image is built from the same sources and started beside the running stack, with the
# settings of the php container passed in, because the image holds none of its own. It must run as a
# user other than root on the production php.ini, hold no Composer, Xdebug, compiler or .env, and answer
# /health with every backing service ok. The container is removed however the check ends.
PROD_IMAGE := crm-api:prod-check
PROD_CONTAINER := crm-prod-check
PROD_SETTINGS := DATABASE_URL RABBITMQ_URL REDIS_URL ELASTICSEARCH_URL OTEL_SDK_DISABLED OTEL_EXPORTER_OTLP_ENDPOINT

define PROD_IMAGE_IS_CLEAN
test "$$(id -u)" != 0 && command -v curl > /dev/null \
&& ! command -v composer && ! command -v gcc && ! command -v phpize && ! command -v install-php-extensions \
&& modules=$$(php -m) && ! printf "%s" "$$modules" | grep -qi xdebug && test ! -e .env \
&& php -r "exit(array_keys(require \".env.local.php\") === [\"APP_ENV\"] && !ini_get(\"display_errors\") ? 0 : 1);"
endef

prod-check: ## Build the production image, check it holds no development defaults and serves /health
	docker build --target prod --tag $(PROD_IMAGE) .
	docker run --rm --entrypoint sh $(PROD_IMAGE) -c '$(PROD_IMAGE_IS_CLEAN)' \
		|| { echo 'prod-check: the image runs as root, holds a development tool or default, or lacks curl'; exit 1; }
	@set -u; \
	settings=''; \
	for name in $(PROD_SETTINGS); do \
		value=$$(docker compose exec -T php printenv $$name) || { echo "prod-check: $$name is not set in the php container"; exit 1; }; \
		settings="$$settings --env $$name=$$value"; \
	done; \
	secret=$$(docker run --rm --entrypoint php $(PROD_IMAGE) -r 'echo bin2hex(random_bytes(16));'); \
	network=$$(docker inspect --format '{{range $$name, $$_ := .NetworkSettings.Networks}}{{$$name}}{{end}}' $(PHP_CONTAINER)); \
	docker rm --force $(PROD_CONTAINER) > /dev/null 2>&1; \
	trap 'docker rm --force $(PROD_CONTAINER) > /dev/null 2>&1' EXIT INT TERM; \
	docker run --detach --name $(PROD_CONTAINER) --network "$$network" $$settings \
		--env APP_SECRET="$$secret" --env DEFAULT_URI=http://localhost --env OTEL_SERVICE_NAME=crm-prod-check \
		--env SERVER_NAME=:80 $(PROD_IMAGE) > /dev/null; \
	for attempt in $$(seq 30); do \
		answer=$$(docker exec $(PROD_CONTAINER) curl -s -w ' HTTP %{http_code}' http://localhost/health 2> /dev/null); \
		case "$$answer" in *'"status":"ok"'*' HTTP 200') echo "prod-check: $$answer"; exit 0;; esac; \
		sleep 1; \
	done; \
	echo "prod-check: /health answered: $$answer"; \
	docker logs --tail 50 $(PROD_CONTAINER); \
	exit 1

infection: ## Run mutation testing on Domain and Application
	docker compose exec -e XDEBUG_MODE=coverage php vendor/bin/infection --threads=max --no-progress --show-mutations --with-uncovered

audit: ## Audit Composer dependencies for known vulnerabilities
	$(PHP) composer audit

qa: ## Full quality gate: cs, rector, stan, deptrac, test
	$(MAKE) cs
	$(MAKE) rector
	$(MAKE) stan
	$(MAKE) deptrac
	$(MAKE) test
