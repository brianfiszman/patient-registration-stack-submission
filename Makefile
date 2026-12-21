SHELL := /bin/sh
COMPOSE := docker compose
BACKEND_REPO := https://github.com/brianfiszman/patient-registration-backend.git
FRONTEND_REPO := https://github.com/brianfiszman/patient-registration-frontend.git

KIND_CLUSTER := patient-registration
K8S_NAMESPACE := patient-registration
K8S_RELEASE := patient-registration
HELM_CHART := charts/patient-registration
SERVICE ?= backend

.PHONY: help install up down reset migrate fresh storage-link backend-test frontend-test check logs sync sync-backend sync-frontend backend-sh frontend-sh ps \
	dev-cluster dev-secrets dev-up dev-down dev-destroy dev-status dev-health dev-logs dev-restart dev-sh dev-migrate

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

# ---------------------------------------------------------------------------
# Kubernetes development environment
# ---------------------------------------------------------------------------

dev-cluster: ## Create the local kind cluster and namespace if missing
	@kind get clusters 2>/dev/null | grep -qx $(KIND_CLUSTER) || \
		kind create cluster --name $(KIND_CLUSTER) --wait 120s
	@kubectl create namespace $(K8S_NAMESPACE) --dry-run=client -o yaml | kubectl apply -f - >/dev/null
	@echo "Cluster $(KIND_CLUSTER) ready (context kind-$(KIND_CLUSTER))"

dev-secrets: ## Ensure .env exists and contains an APP_KEY
	@[ -f .env ] || cp .env.example .env
	@if ! grep -qE '^APP_KEY=base64:' .env; then \
		key="base64:$$(openssl rand -base64 32)"; \
		grep -v '^APP_KEY=' .env > .env.tmp; \
		printf 'APP_KEY=%s\n' "$$key" >> .env.tmp; \
		mv .env.tmp .env; \
		echo "Generated APP_KEY in .env"; \
	fi

dev-up: dev-cluster dev-secrets ## Start the environment with hot reload (foreground)
	@set -a; . ./.env; set +a; \
		tilt up

dev-down: ## Stop the environment but keep database and storage data
	@# Tilt applies manifests with kubectl rather than creating a Helm
	@# release, so the workloads are removed directly. PersistentVolumeClaims
	@# are deliberately not deleted so data survives.
	kubectl delete -n $(K8S_NAMESPACE) \
		deployment,statefulset,service,configmap,secret \
		-l app.kubernetes.io/part-of=patient-registration --ignore-not-found
	@echo "Environment stopped. Persistent volumes were kept."

dev-destroy: ## Stop the environment and delete all persistent data
	kubectl delete namespace $(K8S_NAMESPACE) --ignore-not-found --wait
	@echo "Environment and persistent data removed."

dev-status: ## Show pods, services and persistent volume claims
	kubectl get pods,svc,pvc -n $(K8S_NAMESPACE) -o wide

dev-health: ## Show pod health and recent cluster events
	@kubectl get pods -n $(K8S_NAMESPACE)
	@echo ""
	@kubectl get events -n $(K8S_NAMESPACE) --sort-by=.lastTimestamp | tail -n 15

dev-logs: ## Follow logs for one service (SERVICE=backend|worker|frontend|postgres)
	kubectl logs -n $(K8S_NAMESPACE) \
		-l app.kubernetes.io/name=patient-registration-$(SERVICE) \
		--all-containers -f --tail=100

dev-restart: ## Restart one service (SERVICE=backend|worker|frontend|postgres)
	kubectl rollout restart -n $(K8S_NAMESPACE) deploy/patient-registration-$(SERVICE)

dev-sh: ## Open a shell in one service (SERVICE=backend|worker|frontend|postgres)
	kubectl exec -n $(K8S_NAMESPACE) -it deploy/patient-registration-$(SERVICE) -- sh

dev-migrate: ## Run database migrations manually
	kubectl exec -n $(K8S_NAMESPACE) deploy/patient-registration-backend -- \
		php artisan migrate --force
