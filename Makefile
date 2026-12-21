SHELL := /bin/sh
COMPOSE := docker compose
BACKEND_REPO := https://github.com/brianfiszman/patient-registration-backend.git
FRONTEND_REPO := https://github.com/brianfiszman/patient-registration-frontend.git

.PHONY: help install up down reset migrate fresh storage-link backend-test frontend-test check logs sync sync-backend sync-frontend backend-sh frontend-sh ps

help:
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

install: ## Build, start, migrate, and link storage
	$(COMPOSE) up -d --build
	$(MAKE) migrate
	$(MAKE) storage-link

up: ## Build and start all services
	$(COMPOSE) up -d --build

down: ## Stop all services without deleting data
	$(COMPOSE) down

reset: ## Stop all services and delete the database volume
	$(COMPOSE) down -v

migrate: ## Run backend migrations
	$(COMPOSE) run --rm backend php artisan migrate

fresh: ## Recreate the backend schema
	$(COMPOSE) run --rm backend php artisan migrate:fresh --seed

storage-link: ## Link public storage for document photos
	$(COMPOSE) run --rm backend php artisan storage:link

backend-test: ## Run backend quality checks
	$(COMPOSE) run --rm backend composer check

frontend-test: ## Run frontend quality checks
	$(COMPOSE) run --rm frontend npm run check

check: ## Run backend and frontend quality checks
	$(MAKE) backend-test
	$(MAKE) frontend-test

logs: ## Follow logs from all services
	$(COMPOSE) logs -f

sync: ## Pull both subtrees from their upstream repositories
	$(MAKE) sync-backend
	$(MAKE) sync-frontend

sync-backend: ## Pull the backend subtree from main
	git subtree pull --prefix=backend $(BACKEND_REPO) main --squash

sync-frontend: ## Pull the frontend subtree from main
	git subtree pull --prefix=frontend $(FRONTEND_REPO) main --squash

backend-sh: ## Open a shell in the backend container
	$(COMPOSE) exec backend sh

frontend-sh: ## Open a shell in the frontend container
	$(COMPOSE) exec frontend sh

ps: ## Show service status
	$(COMPOSE) ps
