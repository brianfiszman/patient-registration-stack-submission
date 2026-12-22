# Observability

Opt-in observability stack for the local kind development environment. It is
installed in a dedicated `observability` namespace and does not modify the
application chart or the `patient-registration` namespace.

Implemented scope:

- **Phase 1 (Metrics)** — Prometheus, Grafana, kube-state-metrics, node-exporter
  and an application dashboard.
- **Phase 1 P1 additions** — Prometheus alert rules, `postgres-exporter` with a
  PostgreSQL dashboard, and a Laravel `/metrics` endpoint with HTTP/queue
  metrics and ServiceMonitor.
- **Phase 2 (Logs)** — Loki + Grafana Alloy, Laravel stderr logging and a logs
  dashboard.
- **Phase 3 (Traces)** — OpenTelemetry Collector, Grafana Tempo, Laravel
  backend/queue-worker OTLP instrumentation, Loki↔Tempo correlation and a traces
  dashboard.
- **Operational dashboards and queries** — Golden Signals & SLO,
  Infrastructure & Capacity, and Observability Stack dashboards provisioned as
  code, plus a ready-to-use PromQL query guide in
  [promql-queries.md](promql-queries.md).

## Scope and decisions

| Decision | Value |
|---|---|
| Namespace | `observability` |
| Helm releases | `obs` (kube-prometheus-stack), `loki`, `alloy`, `postgres-exporter`, `tempo`, `otel-collector` |
| Metrics chart | `prometheus-community/kube-prometheus-stack` pinned to `96.9.1` |
| Prometheus | `v3.17.0-distroless`, retention `24h`, scrape/evaluation `30s` |
| Grafana | `13.4.0` |
| Logs chart / image | `grafana/loki` chart `7.7.0`, image `grafana/loki:3.6.11` |
| Log collector chart / image | `grafana/alloy` chart `1.17.0`, image `grafana/alloy:v1.23.0` |
| PostgreSQL exporter chart / image | `prometheus-community/prometheus-postgres-exporter` `8.4.0`, image `quay.io/prometheuscommunity/postgres-exporter:v0.21.1` |
| Traces chart / image | `grafana/tempo` chart `1.24.4`, image `grafana/tempo:2.9.0` |
| OTel Collector chart / image | `open-telemetry/opentelemetry-collector` chart `0.185.0` (contrib image `0.167.0`) |
| Metrics components | Prometheus, Grafana, kube-state-metrics, node-exporter, Prometheus Operator, postgres-exporter |
| Metrics scrape targets | kubelet/cAdvisor, kube-state-metrics, node-exporter, Grafana, Prometheus/operator, postgres-exporter, Laravel backend `/metrics`, Tempo, OTel Collector |
| Log source | All pods in `patient-registration` (backend, worker, frontend, postgres, migration Jobs) |
| Trace source | Laravel backend HTTP requests and queue jobs (worker), exported over OTLP/HTTP to the OTel Collector |
| Loki mode | `SingleBinary`, filesystem storage on ephemeral `emptyDir`, `48h` retention |
| Tempo mode | single binary, local filesystem on ephemeral storage, `24h` retention, metrics-generator `local-blocks` enabled for TraceQL metrics/Drilldown |
| Alerting | Alertmanager disabled in dev; custom Prometheus rules in `observability/manifests/alert-rules.yaml` enabled |
| Default Prometheus rules | Disabled in dev (`defaultRules.create: false`); project-specific dev rules are loaded instead |
| Storage | Ephemeral (`emptyDir`); no PVC for Prometheus, Grafana, Loki or Tempo in dev |
| Access | `kubectl port-forward` via `make obs-urls`; no Ingress/TLS |
| Credentials | Grafana admin credentials and Postgres exporter datasource secret generated in untracked `.env` |
| Context guard | Refuses to run unless `kubectl config current-context` is `kind-patient-registration` |

### Resource budget

Target budget:

- Phase 1 (metrics): <= 1 GB
- Phase 1 + Phase 2 (metrics + logs): <= 1.5 GB
- Including Phase 3 traces: <= 2 GB

Configured resources:

| Component | CPU request/limit | Memory request/limit | Observed memory (dev) |
|---|---|---|---|
| Grafana (3 containers incl. sidecars) | 70m / 700m | 192Mi / 640Mi | ~277Mi + ~157Mi sidecars |
| Prometheus | 100m / 500m | 256Mi / 512Mi | ~142Mi + ~9Mi reloader |
| Prometheus Operator | 50m / 250m | 128Mi / 256Mi | ~27Mi |
| kube-state-metrics | 20m / 100m | 64Mi / 256Mi | ~28Mi |
| node-exporter | 10m / 100m | 24Mi / 64Mi | ~15Mi |
| Loki (SingleBinary) | 50m / 300m | 128Mi / 384Mi | ~52Mi |
| Grafana Alloy (DaemonSet) | 20m / 150m | 64Mi / 256Mi | ~63Mi |
| postgres-exporter | 10m / 100m | 32Mi / 128Mi | ~9Mi |
| Tempo (single binary) | 50m / 300m | 128Mi / 384Mi | ~70Mi |
| OTel Collector | 50m / 300m | 64Mi / 256Mi | ~70Mi |

Measured total working set in the `observability` namespace with the
application running: **~0.9-1.0 GiB** (~918 MiB observed on the clean
checkout), within the Phase 1+2+3 <= 2 GB budget.

## Commands

```bash
make obs-up       # install/upgrade metrics + logs + traces + exporter, apply alerts and dashboards
make obs-status   # show Helm releases, observability pods and services
make obs-urls     # port-forward Grafana (3000), Prometheus (9090) and Tempo (3200)
make obs-down     # remove observability releases/namespace only; app data untouched
```

`make obs-up` is idempotent and can be re-run to reconcile all Helm releases.
It calls `make obs-secrets`, which adds `GRAFANA_ADMIN_USER` and a generated
`GRAFANA_ADMIN_PASSWORD` to the untracked `.env` file if missing, then creates
the `grafana-admin` Secret in the `observability` namespace. It also creates
the `postgres-exporter-datasource` Secret from the `.env` database credentials;
no credentials are committed to Git. ServiceMonitors, PrometheusRules and
dashboards are applied at the end of `make obs-up`, so allow ~60-90 seconds
(about 1-2 minutes) after it returns for Prometheus to discover the
backend/OTel targets, load the rules and complete the first evaluation (early
health checks may briefly show those targets/rules as `unknown`).

Ports can be overridden if needed:

```bash
make obs-urls OBS_GRAFANA_PORT=3001 OBS_PROMETHEUS_PORT=9091 OBS_TEMPO_PORT=3201
```

Grafana login:

- URL: http://localhost:3000
- User: value of `GRAFANA_ADMIN_USER` in `.env` (default `admin`)
- Password: value of `GRAFANA_ADMIN_PASSWORD` in `.env`

## Alert rules

`observability/manifests/alert-rules.yaml` defines a `PrometheusRule` labeled
`release: obs`, selected by the Prometheus Operator. Rules are evaluated by
Prometheus and visible at http://localhost:9090/alerts and `/api/v1/alerts`
(Alertmanager is disabled in dev, so no external notifications are sent).

Rules scoped to `patient-registration`:

- `PatientRegistrationMigrationJobFailed` — a `patient-registration-migrate-*`
  Job has failed pods (30s).
- `PatientRegistrationDeploymentUnavailable` — available replicas are below
  desired replicas (1m).
- `PatientRegistrationPodCrashLooping` — `CrashLoopBackOff` or more than one
  container restart in 10m (1m).
- `PatientRegistrationPodRestartingFrequently` — more than two container
  restarts in 15m.
- `PatientRegistrationPostgresNotReady` — the Postgres pod is not Ready for
  more than 1m.

## PostgreSQL exporter and dashboard

- `observability/postgres-exporter-values.yaml` configures
  `prometheus-community/prometheus-postgres-exporter` with
  `config.datasourceSecret` pointing at `postgres-exporter-datasource`
  (`DATA_SOURCE_NAME` built by `make obs-up` from `.env`), and a ServiceMonitor
  labeled `release: obs`.
- Exposes `pg_up`, connections by state, `pg_settings_max_connections`,
  `pg_database_size_bytes`, `pg_wal_size_bytes`, transaction/tuple rates, cache
  hit stats, locks by mode and deadlocks.
- Grafana dashboard **Patient Registration - PostgreSQL** (15 panels) is
  provisioned from `observability/manifests/postgres-dashboard-configmap.yaml`.

## Laravel application metrics

The backend exposes a lightweight Prometheus endpoint at `GET /metrics` (no
extra Composer dependency):

- `backend/app/Support/MetricsStore.php` — flock-protected JSON store on the
  shared storage PVC (`storage/framework/metrics/metrics.json`), shared by the
  backend and queue worker.
- `backend/app/Http/Middleware/CollectHttpMetrics.php` — records
  `laravel_http_requests_total{method,route,status}` and
  `laravel_http_request_duration_seconds_{sum,count}` using the route template
  URI (not raw URLs or patient data). Health/probe paths (`/metrics`, `/up`,
  `/health`) are excluded and unmatched routes use `route="unmatched"`.
- `backend/app/Http/Controllers/MetricsController.php` — renders Prometheus text
  format (HTTP metrics, queue counters, current queue depth from `jobs` and
  failed job count from `failed_jobs`).
- `backend/app/Providers/AppServiceProvider.php` — listens to `JobProcessed` /
  `JobFailed` to increment `laravel_queue_jobs_processed_total` /
  `laravel_queue_jobs_failed_total`.
- `observability/manifests/backend-metrics-servicemonitor.yaml` — ServiceMonitor
  scraping `patient-registration-backend` port `http` at path `/metrics` every
  30s, labeled `release: obs`.

Note: these are application-subtree changes in `backend/`. Per the repository
workflow they should also be mirrored upstream in the standalone backend
repository and synced back with `make sync-backend`.

## Application logging (Phase 2)

- `backend/config/logging.php` configures the `stderr` channel with Monolog's
  `JsonFormatter` (`includeStacktraces: true`, `ignoreEmptyContextAndExtra:
  true`): every record is emitted as one JSON line to `php://stderr`, and
  exception stack traces are embedded inline (array of `file:line` entries) in
  the same line. `LOG_STDERR_FORMATTER` can override the formatter class.
  Laravel's `ContextLogProcessor` merges Laravel Context into the JSON
  `extra` object, so `trace_id` / `span_id` / `request_id` appear on each
  record when present.
- `charts/patient-registration/values.yaml` defaults Laravel to
  `LOG_CHANNEL=stack`, `LOG_STACK=single`.
- `charts/patient-registration/values-dev.yaml` overrides `app.logChannel` to
  `stderr`, so backend, queue worker and migration Job write structured JSON
  logs to container stderr (visible with `kubectl logs` and collected by
  Alloy). The root `compose.yaml` uses `LOG_CHANNEL=${LOG_CHANNEL:-stderr}` and
  `backend/.env.example` defaults to `stderr` for standalone Compose.
- `App\Http\Middleware\LogHttpRequests` is appended after `CollectHttpMetrics`
  (with `TraceRequests` kept outermost) and emits one `http.request` INFO log per
  non-probe request, including rendered 4xx/5xx errors: `request_id`, `method`,
  `path` without query string, `route` template, `status`, `duration_ms` and
  `trace_id`. It accepts a safe `X-Request-Id`
  (`[A-Za-z0-9][A-Za-z0-9._:-]{0,127}`) or generates a 32-hex id, stores it in
  Context and sets the response `X-Request-Id` header. `/up`, `/health` and
  `/metrics` are excluded from access logs; no bodies or PII are logged.
- Queue lifecycle logs from `AppServiceProvider` emit `queue.job.processing` /
  `queue.job.processed` (INFO) and `queue.job.failed` (ERROR), with `job`,
  `queue`, `attempt`, `duration_ms`, `status`, `request_id`, `trace_id`.
  Failures add the exception class and safe `file:line` `exception_trace`
  frames only (never the exception message/args). Context propagates to worker
  jobs through Laravel's `illuminate:log:context` queue payload; no payload/PII
  is logged.
- `RegisterPatient` emits the domain event `patient.registered` with only
  `patient_id` (no name, email, phone or document path).
- Accepted non-JSON console lines: `artisan serve` still prints its own plain
  request lines for `/up`/`/metrics`/`/health` probes and startup, and
  `queue:work` prints plain `RUNNING`/`DONE` job lines. Middleware cannot
  suppress those built-in lines, so only non-probe requests produce structured
  `http.request` access logs; all application/queue lifecycle records are
  single-line JSON.
- Laravel's dev `log` mail driver (`MAIL_MAILER=log`) still emits the full
  confirmation email (including patient PII) into worker logs; this is
  development-only and separate from the structured application logs.
- Backend and worker pod templates carry a `checksum/config` annotation of the
  ConfigMap, so changing logging/config values triggers a rollout automatically.
- In development the file `storage/logs/laravel.log` is no longer the active
  log destination for kind/root Compose.

### Log pipeline

1. **Alloy** runs as a DaemonSet with RBAC for `pods` and `pods/log`.
   `discovery.kubernetes` discovers pods; `discovery.relabel` keeps namespace
   `patient-registration` and sets `namespace`, `pod`, `container`, `node` and
   `app` labels; `loki.source.kubernetes` tails container logs through the
   Kubernetes API and pushes them via `loki.write` to
   `http://loki.observability.svc.cluster.local:3100/loki/api/v1/push`.
2. **Loki** runs in `SingleBinary` mode on an ephemeral `emptyDir` with
   filesystem storage, 48h retention and compactor retention enabled. Gateway,
   canary, test pod, memcached caches and the rule sidecar are disabled in dev.
3. **Grafana** discovers the Loki datasource from a ConfigMap labeled
   `grafana_datasource=1` (`uid: loki`).

## Application tracing (Phase 3)

Traces use a small OTLP/HTTP JSON exporter built into Laravel (no Composer
dependency) and flow as:

```
Laravel backend / queue worker
  -> http://otel-collector.observability.svc.cluster.local:4318/v1/traces
  -> OTel Collector (OTLP gRPC)
  -> tempo.observability.svc.cluster.local:4317
  -> Tempo (queried by Grafana, uid: tempo)
```

### Laravel instrumentation

- `backend/app/Support/Tracing/Tracer.php` and `Span.php` — minimal in-process
  tracer that buffers spans per request/job and exports one OTLP/HTTP JSON
  request. Export failures are ignored and bounded by a short timeout (300 ms
  by default) so an unavailable collector can never break the app.
- `backend/config/telemetry.php` — `OTEL_ENABLED` (default `false`),
  `OTEL_EXPORTER_OTLP_ENDPOINT`, `OTEL_SERVICE_NAME`,
  `OTEL_TRACES_SAMPLE_RATIO` (default `1.0`) and `OTEL_EXPORT_TIMEOUT_MS`.
- `backend/app/Http/Middleware/TraceRequests.php` — creates a `SERVER` span per
  HTTP request, honours an incoming W3C `traceparent` header, sets route/method/
  status attributes, excludes `/metrics`, `/up` and `/health`, and adds
  `trace_id`/`span_id` to Laravel `Context` so log records carry the trace id.
  The span is ended and flushed in `terminate()` after the response is sent.
- `backend/app/Providers/TracingServiceProvider.php` — creates `CLIENT` spans
  for SQL queries executed inside an active trace, injects W3C `traceparent`
  into queued job payloads through `Queue::createPayloadUsing()`, and creates a
  `CONSUMER` span per queue job (`JobProcessing` → `JobProcessed`/`JobFailed`),
  linking worker work to the HTTP request that queued it. Failed jobs set the
  span status to error.
- `charts/patient-registration/values.yaml` disables telemetry by default.
  `charts/patient-registration/values-dev.yaml` enables it with the collector
  endpoint. `configmap.yaml` renders the `OTEL_*` variables (included in the
  `checksum/config` rollout annotation), and `worker.yaml` sets
  `OTEL_SERVICE_NAME=patient-registration-worker` so worker spans are
  distinguishable from backend spans.
- Because tracing is disabled unless `OTEL_ENABLED=true`, the backend still
  works without the observability stack and unit/feature tests are unaffected.

### Collector and Tempo

- `observability/otel-collector-values.yaml` installs
  `open-telemetry/opentelemetry-collector` (`0.185.0`) as a single Deployment
  with a `Service` named `otel-collector` (OTLP gRPC `4317`, OTLP HTTP `4318`,
  internal metrics `8888`). Only the traces pipeline is enabled (logs/metrics
  pipelines from the chart defaults are disabled), with `memory_limiter` and
  `batch` processors and an `otlp_grpc` exporter to
  `tempo.observability.svc.cluster.local:4317`. A ServiceMonitor labeled
  `release: obs` scrapes collector metrics.
- `observability/tempo-values.yaml` installs `grafana/tempo` (`1.24.4`,
  image `grafana/tempo:2.9.0`) as a single-replica StatefulSet with local
  filesystem storage on ephemeral storage, 24h retention, reporting disabled,
  64 MB memory ballast and a ServiceMonitor labeled `release: obs`. The Tempo
  metrics-generator is enabled with only the `local-blocks` processor
  (`/tmp/tempo` metrics storage, `/tmp/traces` WAL, `flush_to_storage: false`)
  so Grafana Traces Drilldown and TraceQL metrics (`| rate()`,
  `histogram_over_time`) work without remote-writing metrics to Prometheus.
- `observability/manifests/tempo-datasource-configmap.yaml` provisions the
  Tempo datasource (`uid: tempo`) with node graph enabled and
  traces-to-logs links to Loki. The Loki datasource defines a `TraceID` derived
  field matching `"trace_id":"<32 hex>"` in log lines and links to Tempo.
- `observability/port-forward.sh` and `make obs-urls` also forward Tempo on
  port `3200`.

Note: these are application-subtree changes in `backend/`. Per the repository
workflow they should also be mirrored upstream in the standalone backend
repository and synced back with `make sync-backend`.

## Dashboards provisioned as code

All dashboards are ConfigMaps labeled `grafana_dashboard: "1"`; the Grafana
dashboard sidecar searches all namespaces (`searchNamespace: ALL`) and reloads
them automatically. On re-runs they appear within 10-20 seconds; on a cold
start allow ~1-2 minutes while Grafana installs bundled plugins and provisions
files sequentially.

### `Patient Registration - Stack Overview` (23 panels)

- Stat panels: Pods Ready, Pod Restarts (24h), Deployments Available, Desired
  Replicas, Migration Job Succeeded, Migration Job Failed, PVCs Bound, PVC
  Requested Storage.
- Infrastructure panels: CPU Usage by Pod, Memory Working Set by Pod, Pod
  Restarts Over Time, Pod Ready Status, Deployment Replicas, Migration Job
  Status, Migration Job Duration.
- Laravel panels: HTTP 5xx (5m), HTTP Requests (5m), Queue Depth, Jobs
  Processed (5m), HTTP Requests by Route, Average HTTP Request Duration by
  Route, Queue Depth and Failed Jobs, Queue Job Throughput.

### `Patient Registration - PostgreSQL` (15 panels)

- Stat panels: Postgres Up, Active Connections, Idle Connections, Max
  Connections, Database Size, WAL Size, Cache Hit Ratio, Deadlocks, Rollbacks.
- Time series: Connections by State, Transactions per Second, Tuples per
  Second, Locks by Mode, Block Cache Activity, Database Size Over Time.

### `Patient Registration - Logs` (9 panels)

- Stat panels: Error Log Lines (5m), Log Lines (5m).
- Logs panels: Application Logs, Errors and Exceptions, Backend Logs, Worker
  Logs, Postgres Logs, Migration Job Logs.
- Time series: Log Volume by Pod (lines/min per pod).

### `Patient Registration - Traces` (9 panels)

- Stat panels: Spans Received (5m), Spans Exported (5m), Export Failures (5m),
  Refused Spans (5m).
- Time series: Collector Span Rate, Collector Processor Batch Size.
- Tempo TraceQL tables: Recent Traces, Backend HTTP Spans, Queue Job Spans
  (click a trace id to open the waterfall view in Explore).

### `Patient Registration - Golden Signals & SLO` (16 panels)

- Stat panels: Availability (5m), Request Rate, 5xx Error Ratio (5m), Avg
  Latency (5m), Queue Depth, Failed Jobs, Postgres Up, Active Alerts.
- Time series: HTTP Request Rate by Route and Status, HTTP Error Ratio over
  Time (5xx/4xx), Average HTTP Request Duration by Route, HTTP 5xx Error Ratio
  by Route, Queue Depth and Failed Jobs, Queue Job Rate, Deployment
  Availability Ratio, Pod Restarts (1h).
- Provisioned from `observability/manifests/golden-signals-dashboard-configmap.yaml`.

### `Patient Registration - Infrastructure & Capacity` (18 panels)

- Stat panels: Node CPU Usage, Node Memory Usage, Node Disk Used (/var), App
  CPU (cores), App Memory, Observability Memory, Pods Not Ready, Deployments
  Underprovisioned.
- Time series: Node CPU Usage Over Time, Node Memory Usage Over Time, Node
  Filesystem Used (/var), Node Network Throughput, Pod CPU Usage, Pod Memory
  Working Set, Pod CPU Throttling, Pod Memory vs Limit, Pod Restarts (15m),
  Deployment Replicas: Available vs Desired.
- Provisioned from `observability/manifests/infrastructure-dashboard-configmap.yaml`.

### `Patient Registration - Observability Stack` (21 panels)

- Stat panels: Targets Up, Targets Down, Firing Alerts, Pending Alerts, Config
  Reload OK, Rule Eval Age, Stack Pods Not Ready, Stack Memory.
- Time series: Target Status by Job, Observability Pod Readiness, Prometheus
  TSDB Head Series, Prometheus TSDB WAL and Blocks, Prometheus Rule Evaluation,
  Prometheus Active Queries, OTel Span Pipeline, OTel Exporter Queue
  Utilization, Tempo Span and Trace Rate, Tempo Discarded Spans (5m),
  Observability Memory by Pod.
- Tables: Active Alerts (firing/pending), Targets Down (empty when healthy).
- Provisioned from `observability/manifests/observability-dashboard-configmap.yaml`.

### Prebuilt PromQL queries

`docs/promql-queries.md` collects ready-to-paste PromQL queries for ad-hoc
debugging and for the operational dashboards above: service health/RED,
queue/worker, Kubernetes workloads and migrations, container and node capacity,
PostgreSQL, traces (OTel Collector/Tempo), observability self-monitoring,
alerts, and the label/operator gotchas specific to this stack.

## Runbook

### Clean checkout

Prerequisites: Docker, `kind`, `kubectl`, `helm`, `tilt`, `make` and `curl`.

```bash
git clone https://github.com/brianfiszman/patient-registration-stack-submission.git
cd patient-registration-stack
make dev-up        # creates kind cluster + .env, builds images, runs migrations, starts Tilt (foreground)
```

In a second terminal:

```bash
make obs-up        # installs/upgrades the observability stack and applies alerts/dashboards
make obs-urls      # port-forward Grafana (3000), Prometheus (9090) and Tempo (3200)
```

In a third terminal:

```bash
curl -sf http://localhost:8000/up
curl -s  http://localhost:8000/api/patients
curl -s  http://localhost:8000/metrics | grep -E '^laravel_' | head
```

`make dev-up` creates the untracked `.env` from `.env.example` if missing,
generates `APP_KEY`, and requires `DB_PASSWORD` (`secret` in `.env.example`).
`make obs-up` generates `GRAFANA_ADMIN_USER` / `GRAFANA_ADMIN_PASSWORD` if
missing and builds the `postgres-exporter-datasource` Secret from `.env`.
Never commit `.env`; rotate `GRAFANA_ADMIN_PASSWORD` there and re-run
`make obs-up` if needed.

### Health checks

```bash
make dev-status                         # app pods, services, PVCs
make obs-status                         # observability Helm release, pods, services
kubectl get pods -n observability       # all observability pods Running/Ready

# Prometheus
curl -s http://localhost:9090/api/v1/targets | jq -r '.data.activeTargets[] | "\(.health)\t\(.labels.job)"'
curl -s http://localhost:9090/api/v1/rules   | jq -r '.data.groups[].rules[] | "\(.name)\t\(.state)\t\(.health)"'
curl -s http://localhost:9090/api/v1/alerts  | jq -r '.data.alerts[] | "\(.state)\t\(.labels.alertname)"'

# Grafana API (credentials from .env)
set -a; . ./.env; set +a
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/health
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/datasources \
  | jq -r '.[] | "\(.name)\t\(.type)\t\(.uid)"'
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/dashboards/uid/patient-registration-overview \
  | jq -r '.dashboard.title, (.dashboard.panels | length)'

# Tempo (after generating a trace)
curl -s 'http://localhost:3200/api/search?limit=5' | jq -r '.traces[] | "\(.traceID)\t\(.rootServiceName)\t\(.rootTraceName)"'

# Loki (through Grafana proxy or Explore)
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" -G \
  'http://localhost:3000/api/datasources/proxy/uid/loki/loki/api/v1/query_range' \
  --data-urlencode 'query={namespace="patient-registration"} |= "trace_id"' --data-urlencode 'limit=5'

# Memory working set of the observability namespace (Prometheus)
curl -s -G http://localhost:9090/api/v1/query \
  --data-urlencode 'query=sum(container_memory_working_set_bytes{namespace="observability", container!="", container!="POD"}) / 1024 / 1024'
```

### Common tasks

```bash
make dev-stop            # stop this repo's Tilt on TILT_PORT (default 10350)
make dev-down            # stop Tilt first, then app workloads; PVCs and data preserved
make dev-destroy         # stop Tilt first, then delete app namespace and persistent data
make obs-down            # remove observability namespace only (does not stop Tilt)
make obs-up              # reconcile/upgrade observability stack (idempotent)
make obs-urls OBS_GRAFANA_PORT=3001 OBS_PROMETHEUS_PORT=9091 OBS_TEMPO_PORT=3201
make dev-logs SERVICE=worker
make dev-restart SERVICE=backend
make dev-migrate
```

Generate a request/job trace and inspect it:

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/api/patients
# then open Grafana -> Explore -> Tempo, or:
curl -s 'http://localhost:3200/api/search?q=%7Bresource.service.name%3D%22patient-registration-backend%22%7D' | jq
```

### Troubleshooting

| Symptom | What to check / do |
|---|---|
| `Refusing to manage observability on context ...` or Tilt context guard | Run `kubectl config current-context`; expected `kind-patient-registration`. Run `make dev-cluster`: it restores missing kubeconfig (`kind export kubeconfig`), always selects `kind-patient-registration`, and validates Docker/the kind node container, cluster reachability and Ready nodes. |
| `make dev-up` reports Tilt already running or port `10350` busy | If it is Tilt for this repo, `dev-up` prints the URL and exits 0 (use it, or `make dev-stop` then `make dev-up`). If a foreign process owns `TILT_PORT`, `dev-up` fails with PID/command/cwd and suggests `TILT_PORT=<port> make dev-up`; `make dev-stop` only stops this repo's Tilt and refuses unrelated processes. |
| `make dev-up` fails before Tilt (node container stopped / cluster unreachable / no Ready nodes / missing `lsof`) | Run `make dev-cluster` for clear context/node/cluster errors (`docker start patient-registration-control-plane`, start Docker); `lsof` is required for Tilt port checks. `make dev-down`/`make dev-destroy` stop Tilt first; full teardown is `make dev-stop` (optional) + `make obs-down` + `make dev-down`/`dev-destroy`, then `make dev-up`. |
| `make dev-up` fails with missing `APP_KEY` or `DB_PASSWORD` | Run `make dev-secrets`; inspect `.env` (untracked) and ensure `DB_PASSWORD` is set (`secret` in `.env.example`). |
| `.env` has no Grafana password | Run `make obs-secrets` or `make obs-up`; it appends `GRAFANA_ADMIN_PASSWORD` if missing. |
| Port already in use (`3000`/`9090`/`3200`/`8000`) | Stop old port-forwards (`pkill -f "kubectl port-forward -n observability"`) or override with `OBS_*_PORT=...`; use `make obs-urls OBS_GRAFANA_PORT=3001 OBS_PROMETHEUS_PORT=9091 OBS_TEMPO_PORT=3201`. |
| `make obs-up` fails or namespace hangs terminating | Run `make obs-down`, which deletes the Prometheus CR before the operator and removes the namespace; if it still hangs inspect `kubectl get ns observability -o yaml` for stuck finalizers. |
| Grafana provisioning (`database: failing`, 404 dashboards, sidecar timeout errors on cold start) | The chart's sidecars call the admin provisioning API; on a cold start Grafana installs plugins and writes SQLite while each reload can take longer than the 10s default timeout, cancelling provisioning mid-transaction. `observability/kube-prometheus-stack-values.yaml` sets `REQ_TIMEOUT=120`, distinct `HEALTH_PORT`s (`8084`/`8082`) and Grafana requests `70m`/`192Mi`, limits `700m`/`640Mi`. Re-run `make obs-up`, wait 1-2 minutes and verify `kubectl logs -n observability deploy/obs-grafana -c grafana` / sidecar logs show `200 OK`. If Grafana was already wedged before the fix, delete the Grafana pod once to restart with the corrected values. |
| Dashboard/datasource missing in Grafana | Wait 10-20s on re-runs or ~1-2 minutes on cold start for the sidecars; confirm the ConfigMap has label `grafana_dashboard: "1"` or `grafana_datasource: "1"` and inspect `kubectl logs -n observability deploy/obs-grafana -c grafana-sc-dashboard` / `grafana-sc-datasources`. |
| Prometheus target down | Check the ServiceMonitor has `release: obs`, the Service/port name matches (`http` for backend, `metrics` for collector), and the endpoint responds: `kubectl exec`/port-forward to `/metrics`; inspect Prometheus target page. Right after `make obs-up`, a target or rule showing `unknown` for ~1 minute is expected while Prometheus reloads its config; wait ~60-90s before investigating. |
| No traces in Tempo | Confirm `OTEL_ENABLED=true` and `OTEL_EXPORTER_OTLP_ENDPOINT` in `patient-registration-config`; check backend/worker logs; `kubectl logs -n observability deploy/otel-collector`; test `curl -s http://localhost:3200/ready`; generate a request (`/api/patients`) and search Tempo again. |
| Grafana Drilldown Traces "No data" / Tempo returns "empty ring" for TraceQL metrics | Confirm `tempo.metricsGenerator.enabled: true` with the `local-blocks` processor in `observability/tempo-values.yaml`, check `kubectl logs -n observability tempo-0` has no `metrics-generator is not configured` or `empty ring`, and test `/api/metrics/query_range` with a `rate()` TraceQL query on port 3200 after generating a request (~20-30s). Simple trace search does not use the metrics generator. |
| No logs in Loki | Confirm `LOG_CHANNEL=stderr` in the ConfigMap, `kubectl logs` shows single-line JSON app logs, Alloy is Running and tailing: `kubectl logs -n observability ds/alloy`; verify `namespace="patient-registration"` in LogQL and parse with `\| json` (e.g. `\| json \| message="http.request"` or `request_id` / `trace_id` fields). |
| Test alert stuck firing | Delete temporary resources; `increase()`-based pod alerts stay active until their 10-15 minute window expires; re-check `/api/v1/alerts`. |
| Queue jobs stuck / failed | `kubectl logs -n patient-registration deploy/patient-registration-worker`; `kubectl exec -n patient-registration deploy/patient-registration-backend -- php artisan queue:retry all`; inspect `laravel_queue_depth` / `laravel_queue_failed_jobs` on `/metrics`. |

## Verification performed

Verified against the local kind cluster `patient-registration`:

- **Phase 1 metrics**: all observability pods Ready; Prometheus targets
  **13/13 UP** after Phase 3 (including postgres-exporter, Laravel backend
  `/metrics`, Tempo and OTel Collector); Grafana health ok; Prometheus
  datasource and app dashboard loaded; live queries returned `pods_ready=4`, `restarts_24h=0`, `deployments_available=4`,
  `desired_replicas=4`, `migration_succeeded=1`, `migration_failed=0`, job
  duration 3s, CPU/memory per pod and `PVCs Bound=2` / requested 2 GiB.
- **stderr logging**: triggered an HTTP route that calls `Log::error` (test
  route reverted afterwards); `kubectl logs` for the backend showed
  `local.ERROR: obs-log-test-http`. A `POST /api/patients` request queued the
  confirmation mail; worker `kubectl logs` showed the full email body and queue
  completion; queue drained (`jobs=0`, `failed=0`).
- **Structured JSON logging**: `stderr` uses Monolog `JsonFormatter`;
  backend tests passed (23 tests, 147 assertions, including 10 logging tests)
  and Pint passed (42 files), with `OTEL_ENABLED=true` and `false`. Live kind validation: `GET /api/patients` with
  `X-Request-Id: live-req-001` returned that header and one JSON `http.request`
  line with `request_id`, `method`, `path=/api/patients` (query stripped),
  `route=api/patients`, `status=200`, `duration_ms` and `trace_id`; `/up`
  produced no access log line. `POST /api/patients` emitted
  `patient.registered` with only `patient_id` and the worker emitted
  `queue.job.processing` / `queue.job.processed`
  (`job=App\Mail\PatientConfirmation`, `queue=default`, `attempt=1`,
  `duration_ms`, `status`) inheriting `request_id` and `trace_id` through
  Context; worker logs still include the full dev confirmation email from
  `MAIL_MAILER=log`.
- **Loki + Alloy**: all pods Ready; Alloy tailers opened streams for backend,
  worker, frontend, postgres, storage-link init and migration Job containers;
  Loki labels include `namespace=patient-registration`; LogQL queries returned
  backend, worker, postgres and migration logs including worker mail logs and
  the backend error log; a metric query `sum(count_over_time(...[5m]))`
  returned live counts.
- **Grafana as code**: datasources `Prometheus` (`uid: prometheus`), `Loki`
  (`uid: loki`) and `Tempo` (`uid: tempo`) provisioned automatically;
  the original four dashboards loaded through the API with 23, 15, 9 and 9
  panels; Loki datasource proxy queries succeeded.
- **Operational dashboards**: the three additional dashboards (`Golden Signals
  & SLO` 16 panels, `Infrastructure & Capacity` 18 panels, `Observability
  Stack` 21 panels) provision through the Grafana sidecar from their ConfigMaps
  and load through the API with the expected panel counts; every PromQL
  expression was executed against the live Prometheus over the last hour and
  returns data or a controlled `0` (the Active Alerts and Targets Down tables
  are intentionally empty when everything is healthy). The prebuilt queries are
  documented in `docs/promql-queries.md`.
- **Alert rules**: all 5 rules loaded with `health=ok`. A temporary failed Job
  named `patient-registration-migrate-failtest` triggered
  `PatientRegistrationMigrationJobFailed` firing; a temporary broken Deployment
  `alert-test` fired `PatientRegistrationDeploymentUnavailable`,
  `PatientRegistrationPodRestartingFrequently` and
  `PatientRegistrationPodCrashLooping`; test resources were removed afterwards.
- **PostgreSQL exporter**: `pg_up=1`, active/idle connections, max connections
  100, database size ~8 MB, WAL size 32 MiB, cache hit ratio ~0.99, and
  transaction/tuple/lock/deadlock series were present in Prometheus.
- **Laravel `/metrics`**: after two `GET /api/patients` (200), one unmatched
  404 and one `POST /api/patients` (201), the endpoint reported
  `laravel_http_requests_total{method="GET",route="api/patients",status="200"} 2`,
  the 404 and 201 series, duration sum/count series, and
  `laravel_queue_jobs_processed_total{connection="database",queue="default"} 1`
  after the worker processed the confirmation mail; Prometheus scraped those
  series through the backend ServiceMonitor. Backend tests passed (13 tests,
  50 assertions) and Pint checks passed on changed files.
- **Lifecycle**: `make obs-up` re-run reconciled releases idempotently;
  `make obs-down` removed the observability namespace (~7s) while application
  Deployments, PVCs, migration Job and app endpoints stayed intact; a fresh
  `make obs-up` recreated all resources, datasources and dashboards.
- **Clean-checkout verification**: cloned the pushed repository to a fresh
  directory, deleted the previous kind cluster and created everything from the
  clone. `make dev-up` created the cluster/`.env`, built images, ran migrations
  in order and brought up postgres, backend, worker and frontend (~80s);
  `curl /up` returned 200. A first `make obs-up` served Prometheus/Loki/Tempo
  correctly but exposed a Grafana cold-start provisioning bug
  (`database: failing`, SQLite lock contention, sidecar reload timeouts and
  missing dashboards). After setting `REQ_TIMEOUT=120` and distinct sidecar
  health ports and raising Grafana resources (`5ead169`), `make obs-down` +
  fresh `make obs-up` succeeded cleanly: Grafana 3/3 Running with 0 restarts,
  health `database: ok`, 3 datasources and all 4 dashboards existing at that
  commit loaded (23/9/15/9 panels); Prometheus settled at 13/13 targets UP and 5 rules `health=ok`,
  alert count 0, `pg_up=1`, Laravel and OTel Collector series scraped; Tempo
  returned traces and Loki returned worker logs with `trace_id`; total
  observability working set was ~918 MiB. On this cold start Prometheus
  targets/rules took ~60-90s to appear/evaluate and Grafana dashboards ~2-2.5
  minutes to finish provisioning (bundled plugin installs + sequential file
  provisioning), while re-runs are fast.
- **Traces**:
  - `GET /api/patients` produced a Tempo trace with a
    `patient-registration-backend` SERVER span `GET /api/patients`
    (`http.response.status_code=200`) and a child CLIENT span
    `SELECT patients` (`db.system.name=postgresql`).
  - `POST /api/patients` produced one trace containing 8 spans across two
    services: backend `POST /api/patients` SERVER span plus three DB child spans
    (`SELECT patients`, `INSERT patients`, `INSERT jobs`), and worker
    `queue App\Mail\PatientConfirmation` CONSUMER span (parent span id equals
    the backend POST span id) plus three DB child spans (`SELECT patients`,
    `SELECT jobs`, `DELETE jobs`). This confirms W3C `traceparent` propagation
    from the HTTP request into the queued job.
  - Tempo reported `tempo_ingester_traces_created_total=11` and
    `tempo_distributor_spans_received_total=34` during the test run; collector
    metrics reported `otelcol_receiver_accepted_spans{receiver="otlp",transport="http"} 2`
    and `otelcol_exporter_sent_spans{exporter="otlp_grpc",...} 2` for a GET test
    after removing the debug exporter.
  - Worker log lines included
    `{"trace_id":"e510ec0dee861bc5c0b16d73c53ca399","span_id":"2bb016eb4576f1fc"}`;
    the Loki derived field was provisioned as
    `matcherRegex: "trace_id":"([a-f0-9]{32})"` with
    `url: ${__value.raw}` linking to `datasourceUid: tempo`, and a LogQL query
    for `trace_id` returned the worker stream. The Tempo datasource was
    provisioned with traces-to-logs links back to Loki.
  - Grafana dashboard **Patient Registration - Traces** loaded with 9 panels and
    TraceQL search (`{resource.service.name="patient-registration-backend" && span.http.request.method="POST"}`)
    returned the POST traces; Prometheus scraped OTel Collector metrics (e.g.
    accepted/exported span rates and batch size).
  - Backend tests passed (13 tests, 50 assertions) and Pint checks passed on
    changed files after Phase 3.
- **Resource budget**: observed ~918 MiB working set for the observability
  namespace on the clean checkout, within the 2 GB budget including traces.

## Known limitations

- Prometheus, Grafana, Loki and Tempo are ephemeral: `make obs-down` /
  `make obs-up` starts with empty TSDB, log and trace storage; Loki retention
  is 48h and Tempo retention is 24h. Grafana's SQLite database and downloaded
  plugins are also ephemeral, so a fresh install takes ~1-2 minutes to install
  bundled plugins and provision dashboards.
- Alertmanager and external notifications are disabled in dev; alerts are
  evaluated in Prometheus only. The temporary test resources used to validate
  alerts were removed, though `increase()`-based pod alerts can remain active
  for their 10-15 minute window.
- Tracing is a lightweight manual OTLP exporter for Laravel: it instruments
  HTTP requests, SQL queries and queue jobs only (no frontend/browser spans and
  no full OpenTelemetry PHP auto-instrumentation). Spans are buffered per
  request/job and exported on termination; export errors are silently ignored
  and can drop spans, and SQL text is truncated to 500 characters without
  bindings.
- Container logs are collected as lines; multi-line PHP stack traces can appear
  as separate log entries unless a Loki multiline stage is added later. Trace
  context is appended to the log record as extra fields, so the `trace_id`
  fragment may appear on its own line for multi-line log messages.
- Laravel metrics use a dev-only file-backed store on the shared PVC,
  `/metrics` is unauthenticated in dev, and counters reset if that storage is
  wiped. Backend subtree changes need to be mirrored upstream.
- kubelet volume usage metrics are unavailable in local kind; the PVC panels use
  kube-state-metrics bound status and requested capacity instead.
- The stack runs on the single-node kind cluster only; there is no HA,
  Ingress/TLS or external secret manager.
