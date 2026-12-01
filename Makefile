SHELL := /bin/sh
APP := docker compose run --rm app

.PHONY: help build up down restart sh install migrate seed fresh test lint fix check logs

help:
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-14s\033[0m %s\n", $$1, $$2}'

build: ## Build the development image
	docker compose build

up: ## Start the API, worker, and PostgreSQL
	docker compose up -d

down: ## Stop the containers
	docker compose down

restart: down up ## Restart the containers

sh: ## Open a shell inside the application container
	docker compose exec app sh

install: ## Install Composer dependencies
	$(APP) composer install --no-interaction --prefer-dist

migrate: ## Run pending migrations
	$(APP) php artisan migrate

seed: ## Run the seeders
	$(APP) php artisan db:seed

fresh: ## Recreate the schema and seed it
	$(APP) php artisan migrate:fresh --seed

test: ## Run the test suite
	$(APP) composer test

lint: ## Check code style
	$(APP) composer lint

fix: ## Apply code style fixes
	$(APP) composer fix

check: ## Run style, tests, and security audit
	$(APP) composer check

logs: ## Follow application and worker logs
	docker compose logs -f app worker
