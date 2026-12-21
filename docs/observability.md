# Observability

Opt-in observability stack for the local kind development environment. It is
installed in a dedicated `observability` namespace and does not modify the
application chart or the `patient-registration` namespace.

This document covers **Phase 1 (Metrics)** of the observability backlog. Logs
(Loki + Alloy) and traces (OpenTelemetry + Tempo/Jaeger) are planned in later
phases; see the [GitHub Project](https://github.com/users/brianfiszman/projects/8).

## Scope and decisions

| Decision | Value |
|---|---|
| Namespace | `observability` |
| Helm release | `obs` |
| Chart | `prometheus-community/kube-prometheus-stack` pinned to `96.9.1` |
| Prometheus | `v3.17.0-distroless`, retention `24h`, scrape/evaluation `30s` |
| Grafana | `13.4.0` |
| Components | Prometheus, Grafana, kube-state-metrics, node-exporter, Prometheus Operator |
| Metrics scrape targets | kubelet (cAdvisor container metrics), kube-state-metrics, node-exporter, Grafana, Prometheus/operator |
| Alertmanager | Disabled in dev; alert rules are a later backlog item |
| Default Prometheus rules | Disabled in dev (`defaultRules.create: false`) |
| Storage | Ephemeral (`emptyDir`); no PVC for Prometheus/Grafana in dev |
| Access | `kubectl port-forward` via `make obs-urls`; no Ingress/TLS |
| Credentials | Grafana admin credentials generated in untracked `.env`, stored in Kubernetes Secret `grafana-admin` |
| Context guard | Refuses to run unless `kubectl config current-context` is `kind-patient-registration` |

### Resource budget

Target budget:

- Phase 1 (metrics): <= 1 GB total for observability.
- Phase 1 + Phase 2 (metrics + logs): <= 1.5 GB.
- Including Phase 3 traces: <= 2 GB.

Phase 1 requests and limits are configured in
`observability/kube-prometheus-stack-values.yaml`:

| Component | CPU request/limit | Memory request/limit | Observed memory (Phase 1) |
|---|---|---|---|
| Grafana (3 containers incl. sidecars) | 70m / 700m | 192Mi / 640Mi | ~360Mi + ~180Mi sidecars |
| Prometheus | 100m / 500m | 256Mi / 512Mi | ~82Mi + 11Mi reloader |
| Prometheus Operator | 50m / 250m | 128Mi / 256Mi | ~65Mi |
| kube-state-metrics | 20m / 100m | 64Mi / 256Mi | ~52Mi |
| node-exporter | 10m / 100m | 24Mi / 64Mi | ~22Mi |

Measured total working set after install and while the app is running:
**~778 MiB**, within the Phase 1 <= 1 GB budget.

## Commands

```bash
make obs-up       # create namespace/secret, install/upgrade kube-prometheus-stack, apply app dashboard
make obs-status   # show Helm release, observability pods and services
make obs-urls     # port-forward Grafana (3000) and Prometheus (9090) in foreground
make obs-down     # remove the observability namespace only; app namespace and data are untouched
```

`make obs-up` is idempotent and can be re-run to upgrade/reconcile the stack.
It calls `make obs-secrets`, which adds `GRAFANA_ADMIN_USER` and a generated
`GRAFANA_ADMIN_PASSWORD` to the untracked `.env` file if missing, then creates
the `grafana-admin` Secret in the `observability` namespace. Credentials are
never committed to Git.

Ports can be overridden if needed:

```bash
make obs-urls OBS_GRAFANA_PORT=3001 OBS_PROMETHEUS_PORT=9091
```

Grafana login:

- URL: http://localhost:3000
- User: value of `GRAFANA_ADMIN_USER` in `.env` (default `admin`)
- Password: value of `GRAFANA_ADMIN_PASSWORD` in `.env`

## Application dashboard

`observability/manifests/app-dashboard-configmap.yaml` is applied by
`make obs-up`. It is a ConfigMap labeled `grafana_dashboard: "1"`; the Grafana
dashboard sidecar searches all namespaces (`searchNamespace: ALL`) and loads
`patient-registration-overview.json` automatically (allowing about 10-20
seconds for the sidecar/reload cycle). No manual Grafana UI configuration is
needed.

The dashboard is scoped to the `patient-registration` namespace and contains
15 panels:

- **Stat panels**: Pods Ready, Pod Restarts (24h), Deployments Available,
  Desired Replicas, Migration Job Succeeded, Migration Job Failed.
- **CPU Usage by Pod (cores)**: container CPU rate per pod (5m average).
- **Memory Working Set by Pod**: container memory working set per pod.
- **Pod Restarts Over Time**: restart increases in 5m windows.
- **Pod Ready Status**: 1 = Ready, 0 = not Ready per pod.
- **Deployment Replicas**: available vs desired replicas per Deployment.
- **Migration Job Status**: succeeded, failed and active pod counts for the
  `patient-registration-migrate-*` Job.
- **Migration Job Duration (seconds)**: completion time minus start time.
- **PVCs Bound**: number of application PVCs in `Bound` phase (expected 2).
- **PVC Requested Storage**: total requested storage for application PVCs.
  (Kind's kubelet does not expose `kubelet_volume_stats_*`, so actual used
  bytes are not shown in this local dev setup.)

## Verification performed

Verified against the local kind cluster `patient-registration`:

- `make obs-up` from a clean state installed the release in ~20 seconds (cached
  images) and all observability pods became Ready:
  `obs-grafana` 3/3, `obs-kube-prometheus-stack-operator` 1/1,
  `obs-kube-state-metrics` 1/1, `obs-prometheus-node-exporter` 1/1,
  `prometheus-obs-kube-prometheus-stack-prometheus-0` 2/2.
- Prometheus targets: **9/9 up** (kube-state-metrics, kubelet x3, node-exporter,
  Grafana, operator, Prometheus x2).
- Grafana `/api/health` returned ok; the `Prometheus` datasource (`uid:
  prometheus`, default) and the 15-panel `Patient Registration - Stack Overview`
  dashboard loaded through the API.
- Live PromQL queries during `make dev-up` returned:
  - `pods_ready = 4`, `pod_restarts_24h = 0`
  - `deployments_available = 4`, `desired_replicas = 4`
  - `migration_succeeded = 1`, `migration_failed = 0`, job duration = 3s
  - CPU and memory series for backend, worker, frontend and postgres
  - `PVCs Bound = 2`, requested storage = 2 GiB
- `make obs-up` re-run was an idempotent no-op upgrade (~3s).
- `make obs-down` removed the observability namespace (~7s) while the
  application Deployments, PVCs, completed migration Job and HTTP endpoints
  remained healthy.
- `make obs-urls` forwarded Grafana and Prometheus successfully from localhost.

## Known limitations

- Prometheus and Grafana are ephemeral: a `make obs-down` / `make obs-up` cycle
  starts with an empty Prometheus TSDB and freshly provisioned Grafana.
- Alertmanager and alert rules are intentionally disabled until the alerting
  backlog item.
- Logs and traces are not part of Phase 1; Laravel currently writes application
  logs to `storage/logs/laravel.log`, which is a Phase 2 prerequisite.
- kubelet volume usage metrics are unavailable in local kind; the PVC panels use
  kube-state-metrics bound status and requested capacity instead.
- The stack runs on the single-node kind cluster only; there is no HA,
  Ingress/TLS or external secret manager.
