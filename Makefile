SHELL := /bin/sh
COMPOSE := docker compose
BACKEND_REPO := https://github.com/brianfiszman/patient-registration-backend.git
FRONTEND_REPO := https://github.com/brianfiszman/patient-registration-frontend.git

KIND_CLUSTER := patient-registration
K8S_NAMESPACE := patient-registration
K8S_RELEASE := patient-registration
HELM_CHART := charts/patient-registration
SERVICE ?= backend
OBS_NAMESPACE := observability
OBS_RELEASE := obs
KPS_CHART_VERSION := 96.9.1
LOKI_CHART_VERSION := 7.7.0
ALLOY_CHART_VERSION := 1.17.0
PG_EXPORTER_CHART_VERSION := 8.4.0
TEMPO_CHART_VERSION := 1.24.4
OTEL_COLLECTOR_CHART_VERSION := 0.185.0
OBS_GRAFANA_PORT ?= 3000
OBS_PROMETHEUS_PORT ?= 9090
OBS_TEMPO_PORT ?= 3200

.PHONY: help install up down reset migrate fresh storage-link backend-test frontend-test check logs sync sync-backend sync-frontend backend-sh frontend-sh ps \
	dev-cluster dev-secrets dev-up dev-down dev-destroy dev-status dev-health dev-logs dev-restart dev-sh dev-migrate \
	obs-check obs-secrets obs-up obs-down obs-status obs-urls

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

# ---------------------------------------------------------------------------
# Observability (opt-in, separate namespace)
# ---------------------------------------------------------------------------

obs-check:
	@current=$$(kubectl config current-context 2>/dev/null || true); \
		if [ "$$current" != "kind-$(KIND_CLUSTER)" ]; then \
			echo "Refusing to manage observability on context '$$current' (expected kind-$(KIND_CLUSTER))."; \
			exit 1; \
		fi
	@kind get clusters 2>/dev/null | grep -qx $(KIND_CLUSTER) || { \
		echo "kind cluster $(KIND_CLUSTER) not found. Run 'make dev-cluster' or 'make dev-up' first."; \
		exit 1; \
	}

obs-secrets: ## Ensure .env contains Grafana admin credentials
	@[ -f .env ] || cp .env.example .env
	@if ! grep -qE '^GRAFANA_ADMIN_USER=.+' .env; then \
		[ -s .env ] && [ -n "$$(tail -c 1 .env)" ] && printf '\n' >> .env; \
		grep -v '^GRAFANA_ADMIN_USER=' .env > .env.tmp || true; \
		printf 'GRAFANA_ADMIN_USER=admin\n' >> .env.tmp; \
		mv .env.tmp .env; \
	fi
	@if ! grep -qE '^GRAFANA_ADMIN_PASSWORD=.+' .env; then \
		[ -s .env ] && [ -n "$$(tail -c 1 .env)" ] && printf '\n' >> .env; \
		password="$$(openssl rand -hex 16)"; \
		grep -v '^GRAFANA_ADMIN_PASSWORD=' .env > .env.tmp || true; \
		printf 'GRAFANA_ADMIN_PASSWORD=%s\n' "$$password" >> .env.tmp; \
		mv .env.tmp .env; \
		echo "Generated GRAFANA_ADMIN_PASSWORD in .env"; \
	fi

obs-up: obs-check obs-secrets ## Install the observability stack and app dashboard
	@set -a; . ./.env; set +a; \
		helm repo add prometheus-community https://prometheus-community.github.io/helm-charts >/dev/null 2>&1 || true; \
		helm repo update prometheus-community >/dev/null; \
		kubectl create namespace $(OBS_NAMESPACE) --dry-run=client -o yaml | kubectl apply -f - >/dev/null; \
		kubectl create secret generic grafana-admin -n $(OBS_NAMESPACE) \
			--from-literal=admin-user="$$GRAFANA_ADMIN_USER" \
			--from-literal=admin-password="$$GRAFANA_ADMIN_PASSWORD" \
			--dry-run=client -o yaml | kubectl apply -f - >/dev/null; \
		helm upgrade --install $(OBS_RELEASE) prometheus-community/kube-prometheus-stack \
			--version $(KPS_CHART_VERSION) \
			--namespace $(OBS_NAMESPACE) \
			-f observability/kube-prometheus-stack-values.yaml \
			--wait --timeout 5m; \
		for i in $$(seq 1 30); do \
			kubectl get statefulset prometheus-$(OBS_RELEASE)-kube-prometheus-stack-prometheus -n $(OBS_NAMESPACE) >/dev/null 2>&1 && break; \
			sleep 1; \
		done; \
		kubectl rollout status statefulset/prometheus-$(OBS_RELEASE)-kube-prometheus-stack-prometheus \
			-n $(OBS_NAMESPACE) --timeout=180s; \
		helm repo add grafana https://grafana.github.io/helm-charts >/dev/null 2>&1 || true; \
		helm repo update grafana >/dev/null; \
		helm upgrade --install loki grafana/loki \
			--version $(LOKI_CHART_VERSION) \
			--namespace $(OBS_NAMESPACE) \
			-f observability/loki-values.yaml \
			--wait --timeout 5m; \
		helm upgrade --install alloy grafana/alloy \
			--version $(ALLOY_CHART_VERSION) \
			--namespace $(OBS_NAMESPACE) \
			-f observability/alloy-values.yaml \
			--wait --timeout 5m; \
		kubectl create secret generic postgres-exporter-datasource -n $(OBS_NAMESPACE) \
			--from-literal=DATA_SOURCE_NAME="postgresql://$${DB_USERNAME:-patient_registration}:$${DB_PASSWORD}@patient-registration-postgres.patient-registration.svc.cluster.local:5432/$${DB_DATABASE:-patient_registration}?sslmode=disable" \
			--dry-run=client -o yaml | kubectl apply -f - >/dev/null; \
		helm upgrade --install postgres-exporter prometheus-community/prometheus-postgres-exporter \
			--version $(PG_EXPORTER_CHART_VERSION) \
			--namespace $(OBS_NAMESPACE) \
			-f observability/postgres-exporter-values.yaml \
			--wait --timeout 3m; \
		helm upgrade --install tempo grafana/tempo \
			--version $(TEMPO_CHART_VERSION) \
			--namespace $(OBS_NAMESPACE) \
			-f observability/tempo-values.yaml \
			--wait --timeout 5m; \
		helm repo add open-telemetry https://open-telemetry.github.io/opentelemetry-helm-charts >/dev/null 2>&1 || true; \
		helm repo update open-telemetry >/dev/null; \
		helm upgrade --install otel-collector open-telemetry/opentelemetry-collector \
			--version $(OTEL_COLLECTOR_CHART_VERSION) \
			--namespace $(OBS_NAMESPACE) \
			-f observability/otel-collector-values.yaml \
			--wait --timeout 3m; \
		kubectl apply -f observability/manifests/alert-rules.yaml >/dev/null; \
		kubectl apply -f observability/manifests/backend-metrics-servicemonitor.yaml >/dev/null; \
		kubectl apply -f observability/manifests/loki-datasource-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/tempo-datasource-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/logs-dashboard-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/postgres-dashboard-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/traces-dashboard-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/app-dashboard-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/golden-signals-dashboard-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/infrastructure-dashboard-configmap.yaml >/dev/null; \
		kubectl apply -f observability/manifests/observability-dashboard-configmap.yaml >/dev/null; \
		echo ""; \
		echo "Observability stack is ready."; \
		echo "Run 'make obs-urls' in another terminal, then open:"; \
		echo "  Grafana:    http://localhost:$(OBS_GRAFANA_PORT)"; \
		echo "  Prometheus: http://localhost:$(OBS_PROMETHEUS_PORT)"; \
		echo "  Tempo:      http://localhost:$(OBS_TEMPO_PORT)"; \
		echo "Grafana user: $$GRAFANA_ADMIN_USER (password stored in .env)"

obs-down: obs-check ## Remove the observability stack (app data is untouched)
	@# Delete the Prometheus CR while the operator is still running so it can
	@# clean up its StatefulSet and remove its finalizer. Otherwise Helm may
	@# delete the operator first and leave the namespace terminating forever.
	@if kubectl get ns $(OBS_NAMESPACE) >/dev/null 2>&1 && \
		kubectl get crd prometheuses.monitoring.coreos.com >/dev/null 2>&1; then \
		kubectl delete prometheus -n $(OBS_NAMESPACE) --all --ignore-not-found --timeout=120s || true; \
	fi
	@if helm status alloy -n $(OBS_NAMESPACE) >/dev/null 2>&1; then helm uninstall alloy -n $(OBS_NAMESPACE) --wait --timeout 2m; fi
	@if helm status loki -n $(OBS_NAMESPACE) >/dev/null 2>&1; then helm uninstall loki -n $(OBS_NAMESPACE) --wait --timeout 2m; fi
	@if helm status otel-collector -n $(OBS_NAMESPACE) >/dev/null 2>&1; then helm uninstall otel-collector -n $(OBS_NAMESPACE) --wait --timeout 2m; fi
	@if helm status tempo -n $(OBS_NAMESPACE) >/dev/null 2>&1; then helm uninstall tempo -n $(OBS_NAMESPACE) --wait --timeout 2m; fi
	@if helm status postgres-exporter -n $(OBS_NAMESPACE) >/dev/null 2>&1; then helm uninstall postgres-exporter -n $(OBS_NAMESPACE) --wait --timeout 2m; fi
	-helm uninstall $(OBS_RELEASE) -n $(OBS_NAMESPACE) --wait --timeout 2m
	@pkill -f "[k]ubectl port-forward -n $(OBS_NAMESPACE)" 2>/dev/null || true
	-kubectl delete namespace $(OBS_NAMESPACE) --ignore-not-found --wait
	@echo "Observability stack removed. Application namespace and data were not touched."

obs-status: obs-check ## Show observability pods, services and Helm release
	@helm status $(OBS_RELEASE) -n $(OBS_NAMESPACE) 2>/dev/null | head -n 6 || echo "Release $(OBS_RELEASE) is not installed."
	@echo ""
	kubectl get pods,svc -n $(OBS_NAMESPACE) -o wide 2>&1 || true

obs-urls: obs-check ## Port-forward Grafana and Prometheus (foreground)
	@OBS_NAMESPACE=$(OBS_NAMESPACE) OBS_GRAFANA_PORT=$(OBS_GRAFANA_PORT) OBS_PROMETHEUS_PORT=$(OBS_PROMETHEUS_PORT) OBS_TEMPO_PORT=$(OBS_TEMPO_PORT) \
		./observability/port-forward.sh
