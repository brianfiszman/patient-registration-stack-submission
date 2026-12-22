# Observability

Opt-in observability stack for the local kind development environment. It is
installed in a dedicated `observability` namespace and does not modify the
application chart or the `patient-registration` namespace.

Implemented phases:

- **Phase 1 (Metrics)** — Prometheus, Grafana, kube-state-metrics, node-exporter
  and an application dashboard.
- **Phase 2 (Logs)** — Loki + Grafana Alloy, Laravel stderr logging and a logs
  dashboard.
- **Phase 3 (Traces)** — planned in the
  [GitHub Project](https://github.com/users/brianfiszman/projects/8) (OpenTelemetry
  Collector + Tempo/Jaeger).

## Scope and decisions

| Decision | Value |
|---|---|
| Namespace | `observability` |
| Helm releases | `obs` (kube-prometheus-stack), `loki`, `alloy` |
| Metrics chart | `prometheus-community/kube-prometheus-stack` pinned to `96.9.1` |
| Prometheus | `v3.17.0-distroless`, retention `24h`, scrape/evaluation `30s` |
| Grafana | `13.4.0` |
| Logs chart / image | `grafana/loki` chart `7.7.0`, image `grafana/loki:3.6.11` |
| Log collector chart / image | `grafana/alloy` chart `1.17.0`, image `grafana/alloy:v1.23.0` |
| Metrics components | Prometheus, Grafana, kube-state-metrics, node-exporter, Prometheus Operator |
| Metrics scrape targets | kubelet/cAdvisor, kube-state-metrics, node-exporter, Grafana, Prometheus/operator |
| Log source | All pods in `patient-registration` (backend, worker, frontend, postgres, migration Jobs) |
| Loki mode | `SingleBinary`, filesystem storage on ephemeral `emptyDir`, `48h` retention |
| Alertmanager | Disabled in dev; alert rules are a later backlog item |
| Default Prometheus rules | Disabled in dev (`defaultRules.create: false`) |
| Storage | Ephemeral (`emptyDir`); no PVC for Prometheus, Grafana or Loki in dev |
| Access | `kubectl port-forward` via `make obs-urls`; no Ingress/TLS |
| Credentials | Grafana admin credentials generated in untracked `.env`, stored in Kubernetes Secret `grafana-admin` |
| Context guard | Refuses to run unless `kubectl config current-context` is `kind-patient-registration` |

### Resource budget

Target budget:

- Phase 1 (metrics): <= 1 GB
- Phase 1 + Phase 2 (metrics + logs): <= 1.5 GB
- Including Phase 3 traces: <= 2 GB

Configured resources:

| Component | CPU request/limit | Memory request/limit | Observed memory (dev) |
|---|---|---|---|
| Grafana (3 containers incl. sidecars) | 70m / 700m | 192Mi / 640Mi | ~335Mi + ~160Mi sidecars |
| Prometheus | 100m / 500m | 256Mi / 512Mi | ~74Mi + ~10Mi reloader |
| Prometheus Operator | 50m / 250m | 128Mi / 256Mi | ~35Mi |
| kube-state-metrics | 20m / 100m | 64Mi / 256Mi | ~34Mi |
| node-exporter | 10m / 100m | 24Mi / 64Mi | ~11Mi |
| Loki (SingleBinary) | 50m / 300m | 128Mi / 384Mi | ~71-100Mi |
| Grafana Alloy (DaemonSet) | 20m / 150m | 64Mi / 256Mi | ~49Mi |

Measured total working set in the `observability` namespace with the
application running: **~775 MiB**, within both the Phase 1 and Phase 1+2
budgets.

## Commands

```bash
make obs-up       # install/upgrade metrics + logs stack and apply dashboards/datasources
make obs-status   # show Helm releases, observability pods and services
make obs-urls     # port-forward Grafana (3000) and Prometheus (9090) in foreground
make obs-down     # remove observability releases/namespace only; app data untouched
```

`make obs-up` is idempotent and can be re-run to reconcile all three Helm
releases. It calls `make obs-secrets`, which adds `GRAFANA_ADMIN_USER` and a
generated `GRAFANA_ADMIN_PASSWORD` to the untracked `.env` file if missing,
then creates the `grafana-admin` Secret in the `observability` namespace.
Credentials are never committed to Git.

Ports can be overridden if needed:

```bash
make obs-urls OBS_GRAFANA_PORT=3001 OBS_PROMETHEUS_PORT=9091
```

Grafana login:

- URL: http://localhost:3000
- User: value of `GRAFANA_ADMIN_USER` in `.env` (default `admin`)
- Password: value of `GRAFANA_ADMIN_PASSWORD` in `.env`

## Application logging (Phase 2)

- `charts/patient-registration/values.yaml` defaults Laravel to
  `LOG_CHANNEL=stack`, `LOG_STACK=single`.
- `charts/patient-registration/values-dev.yaml` overrides `app.logChannel` to
  `stderr`, so backend, queue worker and migration Job write Laravel logs to
  the container stderr stream (visible with `kubectl logs` and collected by
  Alloy).
- Backend and worker pod templates carry a `checksum/config` annotation of the
  ConfigMap, so changing logging/config values triggers a rollout automatically.
- Laravel's `log` mail driver now emits the confirmation email into the worker
  container logs, where it is also searchable in Loki.
- In development the file `storage/logs/laravel.log` is no longer the active
  log destination.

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

## Dashboards provisioned as code

Both dashboards are ConfigMaps labeled `grafana_dashboard: "1"`; the Grafana
dashboard sidecar searches all namespaces (`searchNamespace: ALL`) and reloads
them automatically (allow 10-20 seconds after `make obs-up`).

### `Patient Registration - Stack Overview` (15 panels)

- Stat panels: Pods Ready, Pod Restarts (24h), Deployments Available, Desired
  Replicas, Migration Job Succeeded, Migration Job Failed.
- CPU Usage by Pod, Memory Working Set by Pod, Pod Restarts Over Time, Pod Ready
  Status, Deployment Replicas, Migration Job Status, Migration Job Duration,
  PVCs Bound, PVC Requested Storage.

### `Patient Registration - Logs` (9 panels)

- Stat panels: Error Log Lines (5m), Log Lines (5m).
- Logs panels: Application Logs, Errors and Exceptions, Backend Logs, Worker
  Logs, Postgres Logs, Migration Job Logs.
- Time series: Log Volume by Pod (lines/min per pod).

## Verification performed

Verified against the local kind cluster `patient-registration`:

- **Phase 1 metrics**: all observability pods Ready; Prometheus targets 9/9 UP;
  Grafana health ok; Prometheus datasource and 15-panel app dashboard loaded;
  live queries returned `pods_ready=4`, `restarts_24h=0`,
  `deployments_available=4`, `desired_replicas=4`, `migration_succeeded=1`,
  `migration_failed=0`, job duration 3s, CPU/memory per pod:
  backend/worker/frontend/postgres and `PVCs Bound=2` / requested 2 GiB.
- **stderr logging**: triggered an HTTP route that calls `Log::error` (test
  route reverted afterwards); `kubectl logs` for the backend showed
  `local.ERROR: obs-log-test-http`. A `POST /api/patients` request queued the
  confirmation mail; worker `kubectl logs` showed the full email body and
  queue completion; queue drained (`jobs=0`, `failed=0`).
- **Loki + Alloy**: all pods Ready (`alloy` 1/1, `loki-0` 1/1); Alloy tailers
  opened streams for backend, worker, frontend, postgres, storage-link init and
  migration Job containers; Loki labels include `namespace=patient-registration`;
  LogQL queries returned backend, worker, postgres and migration logs including
  the worker mail log (`carla.logs@gmail.com` / `diego.logs@gmail.com`) and the
  backend error log; a metric query `sum(count_over_time(...[5m]))` returned
  live counts.
- **Grafana as code**: datasources `Prometheus` (`uid: prometheus`) and `Loki`
  (`uid: loki`) provisioned automatically; both dashboards loaded through the
  API with 15 and 9 panels; Loki datasource proxy queries succeeded.
- **Lifecycle**: `make obs-up` re-run reconciled the releases idempotently;
  `make obs-down` removed the observability namespace (~7s) while application
  Deployments, PVCs, migration Job and app endpoints stayed intact; a fresh
  `make obs-up` recreated all metrics/logs resources, datasources and
  dashboards automatically.
- **Resource budget**: observed ~775 MiB working set for the observability
  namespace with the application running.

## Known limitations

- Prometheus, Grafana and Loki are ephemeral: `make obs-down` / `make obs-up`
  starts with empty TSDB and Loki storage; Loki retention is 48h.
- Alertmanager and alert rules are intentionally disabled until the alerting
  backlog item.
- Traces (OpenTelemetry + Tempo/Jaeger) are Phase 3 and not installed yet.
- Container logs are collected as lines; multi-line PHP stack traces can appear
  as separate log entries unless a Loki multiline stage is added later.
- kubelet volume usage metrics are unavailable in local kind; the PVC panels use
  kube-state-metrics bound status and requested capacity instead.
- The stack runs on the single-node kind cluster only; there is no HA,
  Ingress/TLS or external secret manager.
