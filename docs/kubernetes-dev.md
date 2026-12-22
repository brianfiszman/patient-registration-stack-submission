# Kubernetes Development Environment

This document describes the Kubernetes development workflow for the Patient
Registration stack. The workflow is a drop-in alternative to Docker Compose
with the same services, the same data persistence, and hot reload for both
applications.

## Architecture at a glance

```text
                +-------------------------------------------+
                |                kind cluster               |
                |            namespace: patient-registration|
                |                                           |
  browser :5173 |  +------------+     +-------------------+  |
  ------------> |  |  frontend  |---->|      backend      |  | :8000
                |  | Vite dev   |     | php artisan serve |  |
                |  +------------+     +---------+---------+  |
                |                               |            |
                |                     +---------+---------+  |
                |                     |    worker         |  |
                |                     | php artisan       |  |
                |                     | queue:work        |  |
                |                     +---------+---------+  |
                |                               |            |
                |                     +---------v---------+  |
                |                     |    postgres 17    |  |
                |                     |  PVC: pg data     |  |
                |                     +-------------------+  |
                |                       PVC: public storage  |
                +-------------------------------------------+
```

Orchestration uses three layers:

| Layer | Location | Responsibility |
|---|---|---|
| Helm chart | `charts/patient-registration/` | Describes every Kubernetes resource (Deployments, Services, PVCs, ConfigMaps, Secrets, migration Job) with probes, resources, security contexts, and values. |
| Development overlay | `charts/patient-registration/values-dev.yaml` | Development-only overrides layered on top of chart defaults. |
| Orchestrator | `Tiltfile` | Renders the chart, builds dev images, streams source changes into pods (`live_update`), manages port forwards, and enforces startup order with `resource_deps`. |
| Entry points | `Makefile` (`dev-*` targets) | Prerequisites, secrets bootstrap, start/stop, logs, shells, restarts, and migrations. |

Application images used for development live in `dev/docker/`, outside the Git
subtrees, so application repositories are not modified for the Kubernetes
workflow.

## Prerequisites

- Docker (running)
- [kind](https://kind.sigs.k8s.io/)
- `kubectl`
- [Helm](https://helm.sh/) 3+
- [Tilt](https://tilt.dev/)
- `lsof` (used by `make dev-up` and `make dev-stop` to detect and stop Tilt on
  `TILT_PORT`; preinstalled on macOS)

On macOS with Homebrew:

```bash
brew install kind kubectl helm tilt-dev/tap/tilt
```

The `Tiltfile` calls `allow_k8s_contexts('kind-patient-registration')`, so Tilt
refuses to run against any other Kubernetes context.

## Quick start

```bash
make dev-up
```

That single command:

1. Runs `make dev-cluster`: creates the local kind cluster
   `patient-registration` and the `patient-registration` namespace if missing,
   restores the kubeconfig with `kind export kubeconfig` if the
   `kind-patient-registration` context is missing, always selects that
   context, and validates that Docker/the kind node container is running and
   the cluster has at least one Ready node.
2. Runs `make dev-secrets`: ensures an untracked `.env` exists with a generated
   Laravel `APP_KEY`.
3. Checks `TILT_PORT` (default `10350`) for conflicts: if Tilt for this
   repository is already running it prints the URL and exits 0; if another
   process owns the port it fails with PID/command/cwd and suggests
   `TILT_PORT=<port> make dev-up`.
4. Starts `tilt up --port "$(TILT_PORT)"`, which renders the Helm chart, builds
   images on first use, and deploys the stack in dependency order.

Open:

| Service | URL |
|---|---|
| Frontend (Vite + HMR) | http://localhost:5173 |
| Backend API | http://localhost:8000 |
| PostgreSQL | localhost:5434 |
| Tilt UI | http://localhost:10350 (or `http://localhost:<TILT_PORT>`) |

Edit files under `backend/` or `frontend/` normally. Changes are synced into
the running pods; no image rebuild or pod rollout is needed.

Stop the environment:

```bash
make dev-stop      # stop this repository's Tilt on TILT_PORT (Ctrl-C alternative)
make dev-down      # stop Tilt first, then remove workloads; keeps database and storage PVCs
make dev-destroy   # stop Tilt first, then remove the namespace and all persistent data
```

`make dev-down` and `make dev-destroy` depend on `make dev-stop`, so they
never leave a stale Tilt process holding port `10350`. A typical full teardown
is `make dev-stop` (optional), `make obs-down` if observability is running, and
then `make dev-down` or `make dev-destroy`.

## Commands

| Command | Purpose |
|---|---|
| `make dev-up` | Ensure cluster/context/secrets, check `TILT_PORT` for conflicts, start Tilt in the foreground (`tilt up --port "$(TILT_PORT)"`, default `10350`). If this repository's Tilt is already running it prints the URL and exits 0; a foreign process on the port fails with a clear error and a `TILT_PORT=<port>` suggestion. |
| `make dev-stop` | Stop only this repository's Tilt listening on `TILT_PORT`: verifies process cwd and `tilt`/`tilt-dev*` command, sends `TERM`, waits, falls back to `KILL`, and confirms the port is free. Exits 0 if none is running and refuses to kill unrelated processes. |
| `make dev-down` | Runs `make dev-stop`, then deletes Deployments, Services, ConfigMaps and Secrets. PVCs and completed migration Jobs are kept, so data survives and migrations do not re-run unnecessarily. |
| `make dev-destroy` | Runs `make dev-stop`, then deletes the `patient-registration` namespace, including PVCs and Jobs. |
| `make dev-status` | Show pods, services and PVCs. |
| `make dev-health` | Show pods and recent namespace events. |
| `make dev-logs SERVICE=backend` | Follow logs for one service (`backend`, `worker`, `frontend`, `postgres`). |
| `make dev-restart SERVICE=backend` | Restart one Deployment. |
| `make dev-sh SERVICE=backend` | Open a shell inside one service. |
| `make dev-migrate` | Run `php artisan migrate --force` manually in the backend pod. |
| `make dev-cluster` | Create the kind cluster/namespace if missing; restore kubeconfig if the `kind-patient-registration` context is missing; select that context; validate Docker/the kind node container running, cluster reachable and at least one Ready node. |
| `make dev-secrets` | Create `.env` from `.env.example` if missing and append an `APP_KEY` if absent. |

`TILT_PORT` (default `10350`) is configurable for both `make dev-up` and
`make dev-stop`; `lsof` is required for the port checks.

The Docker Compose targets (`make up`, `make down`, `make install`, ...) remain
unchanged and available.

## Startup sequence

The phase ordering is enforced by Tilt `resource_deps` and Kubernetes probes,
not by documentation alone:

1. **Infrastructure** — PostgreSQL Deployment has a TCP `pg_isready`
   startup, readiness and liveness probe (TCP is not available until the real
   server starts, unlike the socket-only temporary server used during initial
   database setup). The migration Job depends on the postgres resource, so it
   is not created until the database is ready.
2. **Migrations** — a Kubernetes `Job` runs
   `php artisan migrate --force` before the API and worker are applied. If the
   Job fails, Tilt does not create or update the dependent resources.
3. **Backend and worker** — both depend on the postgres and migration
   resources. The backend resumes only after the Job completes successfully.
4. **Frontend** — depends on the backend resource, so it is applied only after
   the backend Deployment is healthy (readiness probe on `/up`).

### Migration Job behavior

The migration Job name includes a prefix of a SHA-256 digest of every file in
`backend/database/migrations/`:

```text
patient-registration-migrate-<10-char-digest>
```

- Unchanged migration files produce the same Job name. An already-completed Job
  is left alone, so `migrate` is not re-run on every edit, reload or restart.
- Adding or editing a migration changes the digest and therefore the Job name.
  Tilt applies the new Job, waits for it to complete, and prunes the previous
  one.
- A failed migration leaves the new Job in a failed state and blocks updates to
  the backend and worker until the migration is fixed.

The Job is a plain Job rather than a Helm hook because Tilt renders the chart
with `helm template`, which omits hooks.

## Configuration and secrets

- `charts/patient-registration/values.yaml` holds environment-independent
  defaults. Secrets (`app.key`, `postgres.auth.password`) are empty in Git and
  enforced with Helm `required`.
- `charts/patient-registration/values-dev.yaml` holds development overrides.
- `.env` (git-ignored) is the local source of truth. `make dev-up` exports it
  before running Tilt; the Tiltfile passes `APP_KEY` and `DB_PASSWORD` to Helm
  with `--set`, which renders Secret objects in the cluster.
- Non-secret Laravel environment variables mirror `compose.yaml` and are
  rendered into a ConfigMap.
- The Laravel `APP_KEY` is mounted as a small `.env` file because
  `php artisan key:generate` refuses to run when `APP_KEY` is already present as
  an environment variable. The image entrypoint therefore finds an existing key
  and skips key generation, keeping the key stable across restarts.

## Hot reload

| Service | Source changes | Mechanism | Rebuild required when |
|---|---|---|---|
| Backend | `app/`, `config/`, `database/`, `routes/`, `resources/`, `public/`, `bootstrap/app.php`, `bootstrap/providers.php`, `artisan` | Tilt `sync` copies files into the running container; `php artisan serve` reads files from disk per request. | `composer.json`, `composer.lock`, the dev Dockerfile, or container config changes. |
| Worker | Same paths as backend | Same `sync`, plus `restart_process` supervisor restarts `queue:work` in place after each sync so long-lived workers pick up new code. | Same as backend. |
| Frontend | `src/`, `public/`, `index.html`, `vite.config.ts` | Tilt `sync` copies files into `/app`; Vite detects the change and pushes an HMR update over its WebSocket on port 5173. | `package.json`, `package-lock.json`, the dev Dockerfile, or container config changes. |

Dependencies are installed while building the images, before application source
is copied, so Docker layer caching keeps normal source edits from invalidating
dependency layers. A change to Composer or npm dependencies triggers a rebuild
of only the affected image(s). The worker uses its own image reference
(`patient-registration-backend-worker`) so it can attach a different
`live_update` policy while sharing the same Dockerfile and build cache.

`php artisan serve` is started with `--no-reload`. When a `.env` file exists,
Laravel's serve command otherwise strips environment variables that are not in
its allowlist before spawning the PHP built-in server, which would hide the
ConfigMap/Secret `DB_*` variables from the application. The mounted `.env` does
not change at runtime, so the auto-reload feature that `--no-reload` disables is
not needed.

### Key files

- `Tiltfile` — build definitions, live update sync paths, dependency graph,
  port forwards.
- `charts/patient-registration/` — Helm chart (`Chart.yaml`, `values.yaml`,
  `values-dev.yaml`, `templates/`).
- `dev/docker/backend.Dockerfile` — PHP 8.4 dev image with Composer
  dependencies baked in.
- `dev/docker/frontend.Dockerfile` — Node 22 dev image with npm dependencies
  baked in.
- `charts/patient-registration/templates/postgres.yaml` — Postgres Service,
  init ConfigMap, PVC, Deployment.
- `charts/patient-registration/templates/backend.yaml` — backend Service, PVC,
  Deployment, storage-link init container.
- `charts/patient-registration/templates/worker.yaml` — queue worker
  Deployment.
- `charts/patient-registration/templates/migration-job.yaml` — migration Job.
- `charts/patient-registration/templates/frontend.yaml` — frontend Service and
  Deployment.
- `charts/patient-registration/templates/configmap.yaml` and `secret.yaml` —
  application configuration and secrets.

## Persistence

Two PersistentVolumeClaims survive `make dev-down` and `make dev-up`:

- `patient-registration-postgres-data` — PostgreSQL data directory.
- `patient-registration-storage` — Laravel `storage/` directory, including
  uploaded document photos under `storage/app/public`.

`make dev-destroy` deletes the namespace and therefore both claims.

## Verification performed

The environment was verified end to end against a real kind cluster:

- Cold start from an empty namespace follows postgres → migration Job →
  backend → frontend, with postgres and backend readiness probes gating the
  dependent resources.
- The migration Job completed and created the `patients`, `jobs` and
  `failed_jobs` tables plus the `testing` database from the Postgres init
  script.
- `GET /up` returned `200`; `POST /api/patients` with a JPEG document photo
  returned `201`; the photo was served through `/storage/...`; the queue worker
  drained the job (`jobs=0`, `failed=0`) and logged the confirmation email.
- Editing `backend/routes/api.php` was visible over HTTP within a few
  seconds with the same backend pod, same image, zero restarts, unchanged
  Deployment `resourceVersion`, and no new migration Job. The worker process
  restarted in place inside its existing pod.
- Editing `frontend/src/App.tsx` synced into the frontend pod and Vite pushed a
  `js-update` HMR message over its WebSocket; the frontend pod was not
  restarted.
- Editing `frontend/package.json` rebuilt only the frontend image and recreated
  only the frontend pod; backend and worker were untouched.
- A deliberately broken migration failed its Job and prevented Tilt from
  updating the backend and worker Deployments. Removing the broken migration
  produced a new completed Job and recovery without touching the running
  backend pod.
- Patient rows and uploaded photos remained available after `make dev-down`
  followed by `make dev-up`, and the completed migration Job kept its original
  completion time, so migrations were not re-run on restart.
- The frontend was rendered in a real headless Chrome session: the patient
  list fetched from the backend appeared, and editing `frontend/src/App.tsx`
  updated the DOM through HMR without a document reload (`performance.timeOrigin`
  unchanged and an in-page marker survived).

## Troubleshooting

| Symptom | What to check / do |
|---|---|
| `make dev-up` reports Tilt is already running on `:10350` | An existing Tilt for this repository is active; the command prints `http://localhost:<TILT_PORT>` and exits 0 without starting a second instance. Use it, or run `make dev-stop` (or Ctrl-C in the Tilt terminal) and retry `make dev-up`. |
| `make dev-up` says port `10350` is in use by another process | The listener is not this repository's Tilt (the error shows PID, command and cwd). Do not kill unrelated processes; free the port or start on another port with `TILT_PORT=<port> make dev-up`. `make dev-stop` refuses to stop non-Tilt or foreign-cwd processes. |
| `make dev-up` fails before Tilt starts (kind node not running, cluster unreachable, no Ready nodes, context missing) | Run `make dev-cluster`: it re-exports the kubeconfig if the `kind-patient-registration` context is missing, always selects that context, and validates Docker, the kind node container, cluster reachability and Ready nodes. Start Docker and, if needed, `docker start patient-registration-control-plane`, then retry `make dev-up`. |
| `make dev-stop`/`make dev-up` says `lsof` is missing | `lsof` is required for Tilt port checks; install it (preinstalled on macOS) or stop Tilt with Ctrl-C / use `TILT_PORT=<port>` where applicable. |
| Stale Tilt after `dev-destroy` or `obs-down` | `make dev-down`/`make dev-destroy` stop this repository's Tilt first via `make dev-stop`. For a full reset run `make dev-stop` (optional), `make obs-down` when installed, then `make dev-down` or `make dev-destroy`, and `make dev-up` afterwards; `dev-cluster` restores the kind context/validates the cluster. |

## Limitations

- The environment targets a single-node local kind cluster. The storage PVC is
  `ReadWriteOnce` and shared by the backend and worker; running on a
  multi-node cluster would require shared storage (`ReadWriteMany`) or pod
  affinity.
- The migration Job references the backend image, so a backend image rebuild
  (for example after a dependency change) recreates the Job. The migration
  command is idempotent and reports `Nothing to migrate` when the schema is
  already current; migration files changing is the only case that runs new
  migrations.
- The chart is designed for local development. It does not include Ingress,
  TLS, external secret managers, or production replicas.
- `make dev-up` runs Tilt in the foreground. Stop it with `Ctrl-C` or
  `make dev-stop`, then `make dev-down` to remove cluster workloads while
  keeping data; `make dev-down`/`make dev-destroy` stop Tilt automatically.
