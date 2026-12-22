---
name: observability-dashboards
description: >-
  Use when adding, fixing or validating Grafana dashboards, PromQL queries or
  Tempo TraceQL/Drilldown queries in patient-registration-stack. Triggers:
  dashboard panel or dashboard JSON changes, observability/manifests
  *dashboard-configmap.yaml, prebuilt PromQL queries or docs/promql-queries.md,
  Grafana provisioning/sidecar issues, empty/no-data panels, Drilldown Traces
  empty ring, or checking dashboard queries against live Prometheus/Grafana.
---

# Observability dashboards and PromQL

Repo: `patient-registration-stack`. Observability runs in namespace
`observability` (Grafana 3000, Prometheus 9090, Tempo 3200 via
`make obs-urls`). App lives in `patient-registration`; app DB is
`patient_registration`. Credentials for Grafana API come from untracked
`.env` (`GRAFANA_ADMIN_USER` / `GRAFANA_ADMIN_PASSWORD`); never commit them.

## Dashboard provisioning convention

- Each dashboard is a ConfigMap at
  `observability/manifests/<slug>-dashboard-configmap.yaml`:
  - `metadata.namespace: observability`
  - `metadata.labels: { grafana_dashboard: "1" }`
  - `data.<uid>.json: |` containing pretty JSON indented 4 spaces
  - `uid: patient-registration-<slug>`, title `Patient Registration - <Name>`
  - Grafana JSON: `schemaVersion: 39`, `refresh: "30s"`, time `now-1h`,
    `templating.list: []`, `datasource: { type: prometheus, uid: prometheus }`
    on every panel/target; unique numeric panel `id`; `gridPos` on 24 columns.
- Register every new ConfigMap in the `obs-up` target of `Makefile`
  (`kubectl apply -f observability/manifests/... >/dev/null; \`). `obs-down`
  deletes the namespace, so no cleanup entry is needed.
- Grafana sidecar (`searchNamespace: ALL`) reloads dashboard ConfigMaps
  sequentially through the admin provisioning API. On a re-run allow ~10-30s
  per new dashboard (logs: `POST .../dashboards/reload: 200 OK`); cold start can
  take ~1-2+ minutes for plugins + provisioning. Do not edit Grafana Helm values
  or sidecars for dashboard work.
- Document the dashboard in `docs/observability.md` ("Dashboards provisioned as
  code": title, panel count, stat/series/table summary) and add reusable new
  PromQL to `docs/promql-queries.md`. Keep panel counts consistent everywhere.
- Use existing panel styles: stat with thresholds/units; timeseries with
  `custom.drawStyle: line`, `fillOpacity: 10`, `showPoints: never`; tables with
  `showHeader`, `cellHeight: sm`, instant targets (`instant: true, range: false`).

## Dashboard catalog

| Dashboard | uid | Panels | ConfigMap |
|---|---|---|---|
| Stack Overview | `patient-registration-overview` | 23 | `app-dashboard-configmap.yaml` |
| PostgreSQL | `patient-registration-postgres` | 15 | `postgres-dashboard-configmap.yaml` |
| Logs | `patient-registration-logs` | 9 | `logs-dashboard-configmap.yaml` |
| Traces | `patient-registration-traces` | 9 | `traces-dashboard-configmap.yaml` |
| Golden Signals & SLO | `patient-registration-golden-signals` | 16 | `golden-signals-dashboard-configmap.yaml` |
| Infrastructure & Capacity | `patient-registration-infrastructure` | 18 | `infrastructure-dashboard-configmap.yaml` |
| Observability Stack | `patient-registration-observability` | 21 | `observability-dashboard-configmap.yaml` |

`docs/observability.md` holds architecture/runbook/verification evidence.
`docs/promql-queries.md` is the canonical prebuilt query guide (127 queries,
7 sections + gotchas) used by dashboards and ad-hoc debugging.

## Verified PromQL rules and gotchas

- `or vector(0)` on a labeled metric adds an extra `{}` series with value `0`;
  aggregate first for a single value: use `max(pg_up) or vector(0)`, not
  `pg_up or vector(0)`. It is safe when the LHS is already aggregated to `{}`
  (`sum`, `count`, `min`).
- Ratios/averages: use `clamp_min(denominator, 1e-9)`. `0/0` is `NaN`, and
  `or vector(0)` does not replace a `NaN` sample.
- Binary operators match by full label set: `sum(pg_stat_activity_count{...}) /
  pg_settings_max_connections` returns empty. Use `scalar(max(pg_settings_max_connections))`
  or matching aggregation.
- Laravel HTTP duration is a summary (`laravel_http_request_duration_seconds_sum`
  / `_count`, no buckets): only averages via sum/count; never `histogram_quantile`.
- Laravel queue counters have `connection="database", queue="default"` (worker)
  and `connection="sync", queue="sync"`; filter `connection="database"` for the
  worker queue. `laravel_queue_depth` exists only for the database connection.
- Scope filters: app `namespace="patient-registration"`; stack
  `namespace="observability"`; DB `datname="patient_registration"` on
  database-scoped exporter metrics (`pg_up`, `pg_exporter_*` have no `datname`).
- cAdvisor queries always include `container!="", container!="POD"`.
- OTel Collector span counters have no `_total` suffix
  (`otelcol_receiver_accepted_spans`, `otelcol_exporter_sent_spans`, ...).
  `otelcol_exporter_send_failed_spans` is absent until the first failure; guard
  with `or vector(0)`.
- kind node-exporter has no `/` mountpoint; use `mountpoint="/var"` and
  `fstype!~"tmpfs|overlay"`. Kubelet volume usage is unavailable; use
  kube-state-metrics PVC phase/requested storage.
- Loki and Alloy have no Prometheus ServiceMonitor: no `loki_*` / `alloy_*`
  metrics. Use the Loki datasource and `kube_pod_status_ready` for pod health.
- `kube_pod_status_ready{..., condition="true"} == 0` also matches completed
  migration Job pods. Count unhealthy active pods with
  `... and on(pod) (kube_pod_status_phase{..., phase=~"Running|Pending"} == 1)`.
- Expected-empty in a healthy stack (document "no rows = healthy", do not treat
  as a broken panel): `ALERTS{alertstate=~"firing|pending"}`, `up == 0`, waiting
  reasons, `OOMKilled`, stuck-queue condition. Stats that must show zero should
  use aggregated `count(...) or vector(0)`.
- `prometheus_target_scrape_duration_seconds_sum/_count` remain `0` in this dev
  Prometheus build; do not publish scrape-duration queries.
- Grafana units: `bytes`, `percent` (0-100), `percentunit` (0-1), `ms`, `s`,
  `reqps`, `ops`, `Bps`, `short`. Ratio stats should i.e. `* 100` with `percent`.

## Validation checklist (run against the live stack)

1. Parse each ConfigMap's JSON; assert unique panel IDs and prometheus `uid`.
2. Run every panel target expression with Prometheus
   `/api/v1/query_range` over the last hour (`step=30s`): all must be
   `status=success` and return data except documented intentional empty tables.
3. Confirm Grafana→Prometheus routing with the datasource proxy
   (`/api/datasources/proxy/uid/prometheus/api/v1/query`) and check instant
   panels via `POST /api/ds/query` (JSON `queries` with datasource uid).
4. `kubectl apply --dry-run=client -f <manifest>`, then `make obs-up` (should be
   idempotent, ~7s on re-runs). Wait for sidecar reload 200 OK.
5. Grafana API: `/api/health` (`database: ok`), `/api/search?type=dash-db`
   shows all 7 dashboards, `/api/dashboards/uid/<uid>` shows expected panel
   count (and updated expr/version after a fix). Sidecar logs show no errors.
6. Validate all ```promql blocks in `docs/promql-queries.md` against Prometheus;
   keep the intentional-empty list explicit.
7. Regressions: Prometheus 13/13 targets UP, 5 rules `health=ok`, 0 alerts,
   observability namespace memory < 2 GB, pods Running with 0 restarts.
8. `git diff --check`; only intended files; no `.env`, logs or temp artifacts.

## Grafana Drilldown / Tempo TraceQL

- Drilldown TraceQL metrics (`| rate()`, `histogram_over_time`) call Tempo
  `/api/metrics/query_range` and require the Tempo metrics-generator. In
  `observability/tempo-values.yaml`: `tempo.metricsGenerator.enabled: true`,
  `processor.local_blocks` (`flush_to_storage: false`), storage `/tmp/tempo`,
  traces storage `/tmp/traces`, and
  `tempo.overrides.defaults.metrics_generator.processors: [local-blocks]`.
  Without it Tempo returns `500 ... error finding generators: empty ring`.
  Plain `/api/search` does not use the generator and keeps working.
- Validate with the exact Drilldown query
  `{nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)`
  over last 30m directly on Tempo and through Grafana proxy
  `/api/datasources/proxy/uid/tempo/api/metrics/query_range`: expect HTTP 200
  with `series`/`metrics` (generate `/api/patients` traffic and wait ~20-30s for
  `tempo_metrics_generator_processor_local_blocks_spans_total` to appear).
- `/status/ring` panic in Tempo 2.9.0 is a separate status-handler bug and does
  not block TraceQL metrics once the generator is enabled.
- A Tempo pod restart from `make obs-up` can kill C's `make obs-urls`
  port-forward (`port-forward.sh` exits if any tunnel dies). Restart
  `make obs-urls` for UI/Drilldown checks; for isolated validation use temporary
  port-forwards on alternate ports and clean them up.

## When to use the query guide vs a new panel

- Use `docs/promql-queries.md` for ad-hoc investigation, Prometheus UI/Explore,
  incident triage and copy-paste queries; update it when you discover a new
  reusable diagnostic query (verify it live first).
- Create/modify a dashboard panel only when the signal is needed repeatedly as
  an operational view, needs thresholds/legend/units, or belongs in a dashboard's
  narrative. Keep new dashboards focused (~16-21 panels); prefer adding a panel
  to the matching dashboard over duplicating an existing one.
- Never invent percentiles from the Laravel summary or scrape-duration metrics
  that return 0; document limitations in the guide instead.
