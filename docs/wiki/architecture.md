# Architecture Overview

[Home](README.md)

## Repository layers

The stack repository wraps two vendored application subtrees with runnable
environments:

| Layer | Paths | Responsibility |
|---|---|---|
| Application | `backend/`, `frontend/` | Laravel 13 API + queue worker, React 19 + Vite client (synced from standalone repos via Git subtree) |
| Data | `compose.yaml`, kind PVCs | PostgreSQL 17 (`patient_registration` DB on host port `5434`), uploaded photos in Laravel storage |
| Docker Compose | `compose.yaml`, `Makefile` (up/down/migrate/check/logs/sync) | Simple local stack: frontend `:5173`, backend `:8000`, postgres `:5434` |
| Kubernetes dev | `charts/patient-registration/`, `Tiltfile`, `dev/docker/`, `Makefile` (`dev-*`) | kind cluster `patient-registration`, namespace `patient-registration`, Tilt hot reload, migration Job, PVCs for DB and storage |
| Observability (opt-in) | `observability/`, `docs/observability.md`, `Makefile` (`obs-*`) | Separate namespace `observability`: Prometheus/Grafana, kube-state-metrics, node-exporter, postgres-exporter, Loki/Alloy, OTel Collector/Tempo |
| Agent/docs | `AGENTS.md`, `observability/AGENTS.md`, `.opencode/skills/`, `docs/`, `docs/wiki/` | Rules, skills, memory, runbooks and this wiki |

## Request, log and trace flow

```text
Browser ──► frontend :5173 (Vite HMR in kind)
                │  /api/patients
                ▼
        backend :8000 (php artisan serve, Laravel API)
           │                 │
     PostgreSQL        database queue ──► worker (queue:work)
     (PVC)                                  │ writes confirmation email to stderr log
           │                                │
           └── /metrics (Laravel HTTP/queue metrics) ──► ServiceMonitor ──► Prometheus
                                           │
Backend/worker OTLP traces ──► OTel Collector ──► Tempo (TraceQL search + metrics-generator local-blocks)
Pod stdout/stderr logs ──► Alloy ──► Loki
Prometheus scrapes kubelet/kube-state-metrics/node-exporter/postgres-exporter/Grafana/operator/Tempo/OTel
Grafana reads Prometheus, Loki and Tempo through provisioned datasources
```

## Kubernetes dev sequence

`make dev-up` creates the kind cluster/namespace if needed, ensures `.env` has
an `APP_KEY`, then starts Tilt in the foreground. Tilt renders the Helm chart,
builds development images, syncs source changes into pods and enforces:

1. PostgreSQL Deployment ready (TCP probes).
2. Migration `Job` completes (its name includes a hash of migration files so
   unchanged migrations do not re-run on restarts/edits).
3. Backend and worker Deployments become available.
4. Frontend Deployment is applied after backend readiness.

`make dev-down` deletes workloads but preserves the PostgreSQL and storage PVCs;
`make dev-destroy` removes the namespace and all persistent data. See
[docs/kubernetes-dev.md](../kubernetes-dev.md) and
[Operations & troubleshooting](operations-and-troubleshooting.md).

## Observability topology

- Namespace `observability` is isolated from `patient-registration`.
  `make obs-down` must never touch app workloads, PVCs or the migration Job.
- **Metrics:** kube-prometheus-stack (`obs`) with Prometheus, Grafana,
  kube-state-metrics, node-exporter and operator; `postgres-exporter` plus
  Laravel `/metrics`; five project alert rules.
- **Logs:** Loki (SingleBinary, ephemeral `emptyDir`, 48h) + Grafana Alloy
  DaemonSet tailing all pods in `patient-registration`; Laravel/worker logs go
  to `stderr` and carry trace context.
- **Traces:** OTel Collector receives OTLP from Laravel backend/worker and
  exports to Tempo (single binary, ephemeral storage, 24h) with
  `metricsGenerator` `local-blocks` enabled for TraceQL metrics/Drilldown.
- **Storage/budget:** everything is ephemeral; no PVCs in observability. Total
  working set must stay **< 2 GB** (observed ~0.9-1.1 GiB). Pinned chart versions
  and detailed decisions live in [docs/observability.md](../observability.md)
  and `.opencode/skills/observability-stack/SKILL.md`.
- **Access:** `make obs-urls` port-forwards Grafana `:3000`, Prometheus `:9090`
  and Tempo `:3200`; detailed HTTP URLs are in [Quick links](quick-links.md).
- **Hardening:** Grafana sidecar provisioning requires `REQ_TIMEOUT=120`,
  distinct `HEALTH_PORT` values `8084`/`8082` and Grafana resources
  `70m/700m` CPU, `192Mi/640Mi` memory; do not weaken without evidence.

## Related pages

- [Quick links](quick-links.md) — URLs and dashboards
- [Grafana & PromQL](grafana-and-promql.md) — dashboards and query guide
- [Health & verification](health-and-verification.md) — healthy baseline and checks
- [Operations & troubleshooting](operations-and-troubleshooting.md) — lifecycle and fixes
- [Agents & memory](agents-and-memory.md) — rules, skills and project memory
