SHELL := /bin/sh
COMPOSE := docker compose

.PHONY: help install up down reset migrate storage-link check logs ps

help:
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

install: ## Build, start, migrate, and link storage
	$(COMPOSE) up -d --build
	$(MAKE) migrate
	$(MAKE) storage-link

up: ## Build and start all services
	$(COMPOSE) up -d --build

down: ## Stop services and keep data
	$(COMPOSE) down

reset: ## Stop services and delete the database volume
	$(COMPOSE) down -v

migrate: ## Run database migrations
	$(COMPOSE) run --rm backend php artisan migrate

storage-link: ## Link public storage
	$(COMPOSE) run --rm backend php artisan storage:link

check: ## Run backend and frontend checks
	$(COMPOSE) run --rm backend composer check
	$(COMPOSE) run --rm frontend npm run check

logs: ## Follow service logs
	$(COMPOSE) logs -f

ps: ## Show service status
	$(COMPOSE) ps
