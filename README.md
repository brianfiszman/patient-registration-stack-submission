# Patient Registration Stack

Self-contained stack for the Patient Registration challenge, runnable with
Docker Compose or with a Kubernetes development environment managed by Helm and
Tilt.

The application code is imported from two standalone repositories with Git
subtree:

- `backend/`: Laravel API and queue worker.
- `frontend/`: React client.

See the **[GitHub Wiki](https://github.com/brianfiszman/patient-registration-stack-submission/wiki)**
for navigation, all local URLs/dashboards, architecture, verification,
operations, agent workflow and backlog links.

## Requirements

For Docker Compose:

- Docker with Compose.
- Git.

For the Kubernetes development environment:

- Docker, [kind](https://kind.sigs.k8s.io/), `kubectl`, [Helm](https://helm.sh/)
  and [Tilt](https://tilt.dev/). See
  [docs/kubernetes-dev.md](docs/kubernetes-dev.md).

## Quickstart

```bash
git clone https://github.com/brianfiszman/patient-registration-stack.git
cd patient-registration-stack
cp .env.example .env
make install
```

Services:

| Service | URL |
|---|---|
| Frontend | http://localhost:5173 |
| Backend API | http://localhost:8000 |
| PostgreSQL | localhost:5434 |

Confirmation emails use Laravel's `log` mail driver; in the stack (Compose and
kind) logs go to container stderr as single-line JSON, so the full development
confirmation email appears in the worker logs.

## Commands

```bash
make up             # Build and start all services
make down           # Stop services and keep data
make reset          # Stop services and delete the database volume
make migrate        # Run backend migrations
make storage-link   # Link public storage for document photos
make check          # Run backend and frontend quality gates
make logs           # Follow all service logs
make ps             # Show service status
```

## Kubernetes development environment

For hot reload without image rebuilds or pod restarts, use the Kubernetes
workflow instead of Compose:

```bash
make dev-up         # Ensure cluster/context, start Tilt with hot reload (foreground)
make dev-stop       # Stop this repo's Tilt on TILT_PORT (Ctrl-C alternative)
make dev-status     # Show pods, services and persistent volume claims
make dev-logs SERVICE=backend
make dev-sh SERVICE=backend
make dev-restart SERVICE=frontend
make dev-migrate    # Run migrations manually
make dev-down       # Stop Tilt, remove workloads, keep database and uploaded photos
make dev-destroy    # Stop Tilt, remove the namespace and all persistent data
```

`make dev-up` checks `TILT_PORT` (default `10350`) first: an existing Tilt for
this repository prints its URL and exits 0, while a foreign process holding the
port fails with a clear error and suggests `TILT_PORT=<port> make dev-up`. `make dev-stop`
stops only this repository's Tilt; `make dev-down` and `make dev-destroy` run
it automatically before teardown. `make dev-cluster` restores/selects the
`kind-patient-registration` context and validates the kind node/cluster before
`tilt up` starts.

The entry point is `make dev-up`. Tilt enforces the startup order
(postgres → migration Job → backend and worker → frontend) and syncs source
changes into the running containers:

- Backend edits are served by `php artisan serve` on the next request without a
  rebuild or pod restart.
- The queue worker restarts its process in place after a sync.
- Frontend edits are pushed through Vite HMR over the forwarded port.
- Changes to Composer/package dependencies or container configuration trigger
  an image rebuild of the affected service only.

The Helm chart lives in `charts/patient-registration/`, development Dockerfiles
in `dev/docker/`, and orchestration in `Tiltfile`. See
[docs/kubernetes-dev.md](docs/kubernetes-dev.md) for architecture, startup
sequence details, hot reload mechanics, verification evidence and limitations.

## Observability (opt-in)

A lightweight observability stack can be installed in a separate
`observability` namespace:

```bash
make obs-up         # install/upgrade metrics + logs + traces stack and dashboards/datasources
make obs-status     # show releases, pods and services
make obs-urls       # port-forward Grafana (3000), Prometheus (9090) and Tempo (3200)
make obs-down       # remove observability resources (app data untouched)
```

Metrics use kube-prometheus-stack (Prometheus, Grafana, kube-state-metrics,
node-exporter, alert rules), `postgres-exporter` with a PostgreSQL dashboard,
and Laravel HTTP/queue metrics from the backend `/metrics` endpoint. Logs use
Loki + Grafana Alloy; the dev overlay and root Compose send Laravel, worker and
migration logs to `stderr` as single-line JSON, including structured HTTP access
logs (`http.request`) and queue job lifecycle logs (`queue.job.*`). Traces use
an OpenTelemetry Collector + Tempo, with Laravel backend/queue-worker OTLP
spans and Loki↔Tempo correlation. Application, PostgreSQL, logs and traces
dashboards are provisioned as code. Grafana credentials are generated into the
untracked `.env` file by `make obs-secrets` (called from `make obs-up`). See
[docs/observability.md](docs/observability.md) for architecture, resource
budget, dashboards, alert rules, logging/tracing pipelines and verification
evidence, and [docs/promql-queries.md](docs/promql-queries.md) for the prebuilt
PromQL query guide.

## Synchronizing application code

This repository is the distribution and orchestration layer. Make application
changes in the standalone repositories first:

- https://github.com/brianfiszman/patient-registration-backend
- https://github.com/brianfiszman/patient-registration-frontend

Then pull the updated commits into this stack:

```bash
make sync
```

Or update one side:

```bash
make sync-backend
make sync-frontend
```

Commit the resulting subtree changes in this repository.

Do not squash-merge PRs that establish or update subtrees. Use a merge commit or
fast-forward merge so `git subtree` keeps the history metadata it needs to detect
the current upstream commit.

## Standalone repositories

Each subtree keeps its own README, tests, Dockerfile, and project skill. The
root Compose file is the source of truth for running the complete stack.

## Agent guidance and project memory

Agent entry points live in `AGENTS.md` (root) and `observability/AGENTS.md`,
with reusable playbooks under `.opencode/skills/` (`patient-registration-stack`,
`observability-stack`, `observability-dashboards`,
`observability-verification`). Durable state, decisions, incidents and known
issues are kept in `docs/agent-context.md`. Follow-ups are tracked in GitHub
Project **Patient Registration: Stack Backlog**:
https://github.com/users/brianfiszman/projects/9.
