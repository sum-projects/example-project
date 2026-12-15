.DEFAULT_GOAL := help
.PHONY: help credentials token keycloak-import up up-observability compose-check down logs sh install migrate migration messaging-setup search-setup deals-reindex test-db cs cs-fix stan deptrac rector rector-fix test test-unit test-integration test-functional api-fuzz prod-check infection audit qa

MAKEFLAGS += --no-print-directory
PHP := docker compose exec php
# The one channel test that asks Keycloak for a real token needs the client's secret, passed by name.
PHP_TESTS := docker compose exec -e KEYCLOAK_TOOLS_CLIENT_SECRET php

export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

# One password per account, made the first time any target runs and never overwritten. The file is
# included, so make creates it before it reads the rest, and exported, so every docker compose below
# interpolates the values (compose.yaml fails without them).
CREDENTIALS_FILE := docker/local/credentials.env
CREDENTIAL_NAMES := DATABASE_ADMIN_PASSWORD DATABASE_PASSWORD DATABASE_MONITOR_PASSWORD RABBITMQ_PASSWORD REDIS_PASSWORD ELASTICSEARCH_PASSWORD KEYCLOAK_ADMIN_PASSWORD KEYCLOAK_DATABASE_PASSWORD KEYCLOAK_TOOLS_CLIENT_SECRET

# A clone made before a name existed gets a value for it, as soon as make reads this file; the values
# it already has stay. A new database credential needs the init script of the database to run again.
$(shell test -f $(CREDENTIALS_FILE) && { umask 077; for name in $(CREDENTIAL_NAMES); do \
	grep -q "^$$name=" $(CREDENTIALS_FILE) || { \
		printf '%s=%s\n' "$$name" "$$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')" >> $(CREDENTIALS_FILE); \
		echo "make: added $$name to $(CREDENTIALS_FILE)" >&2; \
	}; \
done; })

$(CREDENTIALS_FILE):
	@mkdir -p $(dir $@)
	@umask 077; for name in $(CREDENTIAL_NAMES); do \
		printf '%s=%s\n' "$$name" "$$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')"; \
	done > $@.tmp && mv $@.tmp $@
	@if docker volume inspect "$$(printf '%s' "$${COMPOSE_PROJECT_NAME:-$(notdir $(CURDIR))}" | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9_-')_database_data" > /dev/null 2>&1; then \
		echo 'Warning: new passwords were made, but a database volume exists and keeps its old ones. Remove it (make down, docker volume rm <project>_database_data) or restore docker/local/credentials.env.' >&2; \
	fi

-include $(CREDENTIALS_FILE)
export $(CREDENTIAL_NAMES)

help: ## List available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-18s %s\n", $$1, $$2}'

credentials: ## Create the certificate authority and the certificates, render the broker and Redis credentials
	docker compose run --rm --build credentials

# The revisions of the credentials are labels on the services: a service whose certificate or credential
# file changed is recreated by `up`, and one that did not is left alone.
REVISIONS_FILE := docker/local/revisions.env
WITH_REVISIONS = set -a; . ./$(REVISIONS_FILE); set +a;

up: credentials ## Build and start the stack, wait until healthy
	@$(WITH_REVISIONS) docker compose up --detach --build --wait

# Telemetry export is off unless the stack is started here. The variable reaches the
# php service through compose.yaml.
up-observability: credentials ## Start the stack with the observability profile and trace export on
	@$(WITH_REVISIONS) OTEL_SDK_DISABLED=false docker compose --profile observability up --detach --build --wait

compose-check: ## Validate the Compose definition, observability and tools profiles included
	docker compose --profile observability --profile tools config --quiet

# The profile is named so that its services are stopped and removed as well.
down: ## Stop and remove the stack, observability services included
	docker compose --profile observability down --remove-orphans

logs: ## Follow the logs (FOLLOW=no prints them and ends)
	docker compose logs $(if $(filter no,$(FOLLOW)),,--follow)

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
	$(PHP_TESTS) vendor/bin/phpunit $(if $(FILTER),--filter '$(FILTER)') $(FILE)

test-unit: ## Run the unit suite
	$(PHP_TESTS) vendor/bin/phpunit --testsuite unit

test-integration: test-db ## Run the integration suite
	$(PHP_TESTS) vendor/bin/phpunit --testsuite integration

test-functional: test-db ## Run the functional suite
	$(PHP_TESTS) vendor/bin/phpunit --testsuite functional

# Tests run against app_test, whose schema comes from the same migrations.
test-db:
	$(PHP) bin/console doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration --quiet

# Schemathesis generates requests from the OpenAPI description and checks every answer against it
# (ADR 0025). It shares the network of the php container, where Caddy serves localhost over HTTPS with
# its own certificate authority; the volume that holds that authority is mounted read-only and its root
# is what the certificate is verified against (ADR 0033). Caddy keeps that directory private to its own
# user, so the container runs as that user. A schema cannot state every rule on values (an
# active currency, no control characters), so a valid-looking request that the API refuses with a 422
# is no failure.
SCHEMATHESIS_IMAGE := schemathesis/schemathesis:4.35.3
# Resolved by the recipe's shell: $(shell) would not see the passwords that make exports, and compose needs them.
PHP_CONTAINER = $$php_container
define REQUIRE_PHP_CONTAINER
php_container=$$(docker compose ps -q php); \
test -n "$$php_container" || { echo 'The php container is not running; start the stack (make up).'; exit 1; }
endef
CADDY_ROOT := /data/caddy/pki/authorities/local/root.crt

# A token of the machine client crm-tools for the API's scope, requested inside the php container from
# the provider's own address and verified against the stack's authority. The secret goes to curl on
# its standard input, never into an argument (ADR 0034).
define REQUEST_TOKEN
printf 'user = "crm-tools:%s"\n' "$$KEYCLOAK_TOOLS_CLIENT_SECRET" \
	| docker compose exec -T php sh -c 'curl -sf --max-time 10 --cacert "$$OIDC_CA_FILE" --config - --data grant_type=client_credentials --data scope=crm-api "$${OIDC_DISCOVERY_URL}protocol/openid-connect/token"' \
	| sed -n 's/.*"access_token":"\([^"]*\)".*/\1/p'
endef

token: ## Print an access token of the client crm-tools (curl -H "Authorization: Bearer $(make -s token)" ...)
	@set -eu; \
	$(REQUIRE_PHP_CONTAINER); \
	token=$$($(REQUEST_TOKEN)); \
	test -n "$$token" || { echo 'token: Keycloak issued no token; is the stack up (make up) and the realm imported?' >&2; exit 1; }; \
	printf '%s\n' "$$token"

keycloak-import: ## Replace the realm crm from docker/keycloak/realm/crm.json and make the API fetch the keys again
	docker compose stop keycloak
	docker compose run --rm --no-deps --entrypoint /opt/keycloak/bin/kc.sh keycloak import --file /opt/keycloak/data/import/crm.json --override true
	@$(WITH_REVISIONS) docker compose up --detach --wait --no-deps keycloak
	$(PHP) bin/console cache:pool:clear cache.api.oidc_discovery --env=dev

api-fuzz: ## Fuzz the Api channel from its OpenAPI description against the running stack
	@set -eu; \
	$(REQUIRE_PHP_CONTAINER); \
	volume=$$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/data"}}{{.Name}}{{end}}{{end}}' $(PHP_CONTAINER)); \
	test -n "$$volume" || { echo 'api-fuzz: the php container has no volume at /data; is the stack up (make up)?'; exit 1; }; \
	credentials=$$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/run/credentials"}}{{.Name}}{{end}}{{end}}' $(PHP_CONTAINER)); \
	test -n "$$credentials" || { echo 'api-fuzz: the php container has no credentials volume; is the stack up (make up)?'; exit 1; }; \
	token=$$($(REQUEST_TOKEN)); \
	test -n "$$token" || { echo 'api-fuzz: Keycloak issued no token for crm-tools'; exit 1; }; \
	answer=$$(printf 'header = "Authorization: Bearer %s"\n' "$$token" | docker compose exec -T php curl -s --cacert $(CADDY_ROOT) -o /dev/null -w '%{http_code}' --config - https://localhost/api/v1/leads); \
	test "$$answer" = 200 || { echo "api-fuzz: GET /api/v1/leads answered $$answer with a token of crm-tools, not 200"; exit 1; }; \
	owner=$$(docker exec $(PHP_CONTAINER) id -u); \
	docker run --rm --user "$$owner" --workdir /tmp --network container:$(PHP_CONTAINER) \
		--volume "$$volume:/data:ro" \
		--mount "type=volume,source=$$credentials,target=/run/credentials,readonly,volume-subpath=public" \
		--volume "$(CURDIR)/docker/schemathesis:/hooks:ro" \
		--env SCHEMATHESIS_HOOKS=/hooks/hooks.py --env KEYCLOAK_TOOLS_CLIENT_SECRET \
		--env OIDC_CA_FILE=/run/credentials/tls/ca.crt --env OIDC_DISCOVERY_URL=https://keycloak:8443/realms/crm/ \
		$(SCHEMATHESIS_IMAGE) run https://localhost/api/doc.json \
		--tls-verify $(CADDY_ROOT) --checks all --exclude-checks positive_data_acceptance --max-examples 50 --no-color

# The production image is built from the same sources and started beside the running stack, with the
# settings of the php container passed in through a temporary file (the URLs carry passwords, which a
# command line would show), because the image holds none of its own. It must run as a
# user other than root on the production php.ini, hold no Composer, Xdebug, compiler or .env, and answer
# /health with every backing service ok. The container is removed however the check ends.
PROD_IMAGE := crm-api:prod-check
PROD_CONTAINER := crm-prod-check
PROD_SETTINGS := DATABASE_URL RABBITMQ_URL REDIS_URL ELASTICSEARCH_URL ELASTICSEARCH_CA_FILE OTEL_SDK_DISABLED OTEL_EXPORTER_OTLP_ENDPOINT OIDC_ISSUER OIDC_AUDIENCE OIDC_DISCOVERY_URL OIDC_CA_FILE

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
	$(REQUIRE_PHP_CONTAINER); \
	settings=$$(mktemp); \
	trap 'docker rm --force $(PROD_CONTAINER) > /dev/null 2>&1; rm -f "$$settings"' EXIT INT TERM; \
	for name in $(PROD_SETTINGS); do \
		value=$$(docker compose exec -T php printenv $$name) || { echo "prod-check: $$name is not set in the php container"; exit 1; }; \
		printf '%s=%s\n' "$$name" "$$value" >> "$$settings"; \
	done; \
	secret=$$(docker run --rm --entrypoint php $(PROD_IMAGE) -r 'echo bin2hex(random_bytes(16));'); \
	printf 'APP_SECRET=%s\nDEFAULT_URI=http://localhost\nOTEL_SERVICE_NAME=crm-prod-check\nSERVER_NAME=:80\n' "$$secret" >> "$$settings"; \
	credentials=$$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/run/credentials"}}{{.Name}}{{end}}{{end}}' $(PHP_CONTAINER)); \
	test -n "$$credentials" || { echo 'prod-check: the php container has no credentials volume; is the stack up (make up)?'; exit 1; }; \
	network=$$(docker inspect --format '{{range $$name, $$_ := .NetworkSettings.Networks}}{{$$name}}{{end}}' $(PHP_CONTAINER)); \
	docker rm --force $(PROD_CONTAINER) > /dev/null 2>&1; \
	docker run --detach --name $(PROD_CONTAINER) --network "$$network" \
		--mount "type=volume,source=$$credentials,target=/run/credentials,readonly,volume-subpath=public" \
		--env-file "$$settings" $(PROD_IMAGE) > /dev/null; \
	for attempt in $$(seq 30); do \
		answer=$$(docker exec $(PROD_CONTAINER) curl -s -w ' HTTP %{http_code}' http://localhost/health 2> /dev/null); \
		case "$$answer" in *'"status":"ok"'*' HTTP 200') healthy=yes; break;; esac; \
		sleep 1; \
	done; \
	if [ "$${healthy:-no}" != yes ]; then \
		echo "prod-check: /health answered: $$answer"; \
		docker logs --tail 50 $(PROD_CONTAINER); \
		exit 1; \
	fi; \
	echo "prod-check: $$answer"; \
	challenge=$$(docker exec $(PROD_CONTAINER) curl -s -i http://localhost/api/v1/leads | tr -d '\r'); \
	for expected in 'HTTP/1.1 401' 'content-type: application/problem+json' 'www-authenticate: Bearer'; do \
		printf '%s' "$$challenge" | grep -qi "^$$expected" || { echo "prod-check: without a token, GET /api/v1/leads did not answer with '$$expected':"; echo "$$challenge"; docker logs --tail 50 $(PROD_CONTAINER); exit 1; }; \
	done; \
	token=$$($(REQUEST_TOKEN)); \
	test -n "$$token" || { echo 'prod-check: Keycloak issued no token for crm-tools'; exit 1; }; \
	authenticated=$$(printf 'header = "Authorization: Bearer %s"\n' "$$token" | docker exec -i $(PROD_CONTAINER) curl -s -o /dev/null -w '%{http_code}' --config - http://localhost/api/v1/leads); \
	test "$$authenticated" = 200 || { echo "prod-check: with a token of crm-tools, GET /api/v1/leads answered $$authenticated, not 200"; docker logs --tail 50 $(PROD_CONTAINER); exit 1; }; \
	echo 'prod-check: GET /api/v1/leads answers 401 without a token and 200 with one'

# Each top-level directory of src with a Domain or an Application (every module and the shared kernel)
# is mutated on its own and must reach the minimum score of infection.json5 by itself, so that a weak
# module cannot hide behind a strong one. A unit without a single mutation fails too, as a whole run did.
# Every unit runs, and the failing ones are named at the end.
MUTATED_UNITS = $(sort $(patsubst src/%/,%,$(dir $(wildcard src/*/Domain src/*/Application))))

infection: ## Run mutation testing on Domain and Application, with the minimum score for each module
	@failed=''; \
	for unit in $(MUTATED_UNITS); do \
		echo "infection: $$unit"; \
		docker compose exec php rm -f var/infection/$$unit.json; \
		docker compose exec -e XDEBUG_MODE=coverage php vendor/bin/infection --threads=max --no-progress --show-mutations --with-uncovered \
			--logger-text=var/infection/$$unit.log --logger-summary-json=var/infection/$$unit.json src/$$unit/ \
		&& docker compose exec php php -r '$$summary = json_decode((string) @file_get_contents($$argv[1]), true); exit(($$summary["stats"]["totalMutantsCount"] ?? 0) > 0 ? 0 : 1);' var/infection/$$unit.json \
		|| failed="$$failed $$unit"; \
	done; \
	test -z "$$failed" || { echo "infection: below the minimum score or failed:$$failed"; exit 1; }; \
	echo 'infection: every unit reached the minimum score: $(MUTATED_UNITS)'

audit: ## Audit Composer dependencies for known vulnerabilities
	$(PHP) composer audit

qa: ## Full quality gate: cs, rector, stan, deptrac, test
	$(MAKE) cs
	$(MAKE) rector
	$(MAKE) stan
	$(MAKE) deptrac
	$(MAKE) test
