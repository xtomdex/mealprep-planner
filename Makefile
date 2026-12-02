.DEFAULT_GOAL := help
.PHONY: help up down wait db-init test cs cs-fix stan deptrac schema check seed \
	prod-build prod-up prod-down prod-smoke

COMPOSE = docker compose
CONSOLE = php bin/console
PROD = $(COMPOSE) --env-file .env.prod.local -f compose.prod.yaml
PROD_URL = http://127.0.0.1:8080

help: ## Show available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-10s %s\n", $$1, $$2}'

up: ## Start PostgreSQL and wait until it accepts connections
	$(COMPOSE) up -d
	@$(MAKE) --no-print-directory wait

down: ## Stop containers (data volume is kept)
	$(COMPOSE) down

wait: ## Block until the database container reports healthy
	@echo "Waiting for PostgreSQL..."
	@until [ "$$(docker inspect --format '{{.State.Health.Status}}' $$($(COMPOSE) ps -q database))" = "healthy" ]; do sleep 1; done
	@echo "PostgreSQL is ready."

db-init: ## Create the dev and test databases and run migrations
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration
	$(CONSOLE) doctrine:database:create --if-not-exists --env=test
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration --env=test

test: ## Run the whole test suite
	vendor/bin/phpunit

cs: ## Check coding style (no changes)
	vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Fix coding style
	vendor/bin/php-cs-fixer fix

stan: ## Static analysis (PHPStan level 8)
	$(CONSOLE) cache:warmup --env=dev --quiet
	vendor/bin/phpstan analyse --no-progress

deptrac: ## Check architecture rules between layers and modules
	vendor/bin/deptrac analyse --no-progress

schema: ## Check the mapping and that the test database matches it (needs make up, db-init)
	$(CONSOLE) doctrine:schema:validate --env=test

check: cs stan deptrac schema test ## Everything CI runs

seed: ## Load demo data (arrives with the seed step)
	@echo "Nothing to seed yet."

prod-build: ## Build the production image
	docker build -t mealprep-planner:prod .

prod-up: prod-build ## Start the production stack (needs .env.prod.local)
	$(PROD) up -d

prod-down: ## Stop the production stack (ARGS=--volumes also deletes its data)
	$(PROD) down $(ARGS)

prod-smoke: ## Check /health and /api/products through nginx
	curl -fsS --retry 10 --retry-delay 1 --retry-connrefused -w '\n%{http_code}\n' $(PROD_URL)/health
	curl -fsS -w '\n%{http_code}\n' $(PROD_URL)/api/products
