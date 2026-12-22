---
name: observability-stack
description: >-
  Use when operating, debugging or changing the opt-in observability stack in
  patient-registration-stack on kind-patient-registration. Triggers: make
  obs-up/obs-down/obs-status/obs-urls, observability/ values or manifests,
  Prometheus/Grafana/Loki/Tempo/OTel Collector/Alloy problems, Grafana
  provisioning or SQLite failures, Tempo TraceQL metrics or Grafana Drilldown
  empty ring, missing metrics/logs/traces, memory budget, port-forward script
  exits, or clean-checkout verification.
---

# Observability Stack Operations

Repo: `patient-registration-stack`; cluster context: `kind-patient-registration`.
Everything runs inside that kind cluster in namespace `observability`; the app
lives in namespace `patient-registration`. Do not target any other kubectl
context. Full reference: `docs/observability.md`; dashboard/query conventions:
`.opencode/skills/observability-dashboards/SKILL.md`.

## Architecture and pinned versions

| Release | Chart / image | Notes |
|---|---|---|
| `obs` | `prometheus-community/kube-prometheus-stack` `96.9.1` | Prometheus `v3.17.0`, Grafana `13.4.0`, kube-state-metrics, node-exporter, operator. Alertmanager and default rules disabled. |
| `loki` | `grafana/loki` `7.7.0`, image `3.6.11` | `SingleBinary`, ephemeral `emptyDir`, `48h` retention. |
| `alloy` | `grafana/alloy` `1.17.0`, image `v1.23.0` | DaemonSet tailing all pods in `patient-registration` via Kubernetes API. |
| `postgres-exporter` | `prometheus-community/prometheus-postgres-exporter` `8.4.0`, image `v0.21.1` | `DATA_SOURCE_NAME` Secret built from untracked `.env`. |
| `tempo` | `grafana/tempo` `1.24.4`, image `2.9.0` | Local trace storage, `24h` retention, metrics-generator `local-blocks` enabled. |
| `otel-collector` | `open-telemetry/opentelemetry-collector` `0.185.0` (contrib `0.167.0`) | Deployment `otel-collector`, OTLP gRPC `4317` / HTTP `4318`, traces pipeline only, exports to `tempo...:4317`. |

App instrumentation lives in the chart/subtree: backend exposes `GET /metrics`
(HTTP + queue counters) scraped through `observability/manifests/backend-metrics-servicemonitor.yaml`;
dev overlay sets `LOG_CHANNEL=stderr` and `OTEL_ENABLED=true` with
`OTEL_EXPORTER_OTLP_ENDPOINT=http://otel-collector.observability.svc.cluster.local:4318`.
Worker spans use `OTEL_SERVICE_NAME=patient-registration-worker`.

## Commands and lifecycle

```bash
make dev-up       # dev-cluster + .env + Tilt app stack (foreground; TILT_PORT preflight)
make dev-stop     # stop only this repo's Tilt on TILT_PORT (default 10350)
make dev-down     # dev-stop first, then remove app workloads; keep PVCs/data
make dev-destroy  # dev-stop first, then delete app namespace and all data
make obs-up       # obs-check + obs-secrets, Helm upgrades, apply manifests (idempotent)
make obs-status   # Helm release status + observability pods/services
make obs-urls     # port-forward Grafana:3000, Prometheus:9090, Tempo:3200 (foreground)
make obs-down     # delete Prometheus CR first, uninstall releases, delete namespace
```

- `make obs-check` refuses to run unless current context is
  `kind-patient-registration` and that kind cluster exists.
- `make dev-cluster` creates the kind cluster/namespace if missing, restores the
  kubeconfig with `kind export kubeconfig` if the context is missing, always
  selects `kind-patient-registration`, and validates Docker/the kind node
  container running, cluster reachability and at least one Ready node.
- `make dev-up` checks `TILT_PORT` (default `10350`) before launching
  `tilt up --port`: an existing Tilt for this repo prints its URL and exits 0;
  a foreign process on the port fails with PID/command/cwd and suggests
  `TILT_PORT=<port> make dev-up`. `make dev-stop` verifies process cwd and
  `tilt`/`tilt-dev*` command, sends `TERM` then falls back to `KILL`, confirms
  the port is free, exits 0 if none is running, and refuses to kill unrelated
  processes. `make dev-down`/`make dev-destroy` depend on `dev-stop`.
- `make obs-secrets` creates untracked `.env` from `.env.example` if needed and
  generates `GRAFANA_ADMIN_USER` / `GRAFANA_ADMIN_PASSWORD`. `make obs-up` also
  creates `grafana-admin` and `postgres-exporter-datasource` Secrets. Never
  commit `.env` or credentials.
- `make obs-up` applies ServiceMonitors, PrometheusRules, datasource ConfigMaps
  and dashboards **at the end**. Wait **~60-90s** (about 1-2 minutes) before
  expecting `patient-registration-backend`, `otel-collector` and rules to be
  discovered/evaluated; `unknown` during that window is normal. Re-runs are
  idempotent (~7s) and must not restart pods when nothing changed.
- `make obs-down` removes only the observability namespace; app Deployments,
  PVCs, migration Job and endpoints must remain. It kills observability
  port-forwards and does not stop Tilt. For a full teardown run
  `make dev-stop` (optional), `make obs-down` when installed, then
  `make dev-down` or `make dev-destroy`; `make dev-up` afterwards restores the
  kind context via `dev-cluster` and preflights `TILT_PORT` cleanly.
- `observability/port-forward.sh` exits the whole script if any one
  port-forward dies. A Tempo/Grafana/Prometheus restart (rollout, eviction)
  kills it: simply re-run `make obs-urls` in a fresh shell. Override ports with
  `OBS_GRAFANA_PORT`, `OBS_PROMETHEUS_PORT`, `OBS_TEMPO_PORT`.
- Prefer `make obs-up` over ad-hoc `kubectl apply` for final state; `obs-up`
  re-applies manifests and reconciles Helm releases.

## Resource budget and storage

- Budget: metrics <=1 GB, +logs <=1.5 GB, +traces <=2 GB total. Observed with
  traces ~0.9-1.1 GiB. Verify live:
  `sum(container_memory_working_set_bytes{namespace="observability",container!="",container!="POD"})/1024/1024`.
- Key resources: Grafana `70m/700m` CPU, `192Mi/640Mi` memory; Prometheus
  `100m/500m`, `256Mi/512Mi`; operator `50m/250m`, `128Mi/256Mi`;
  kube-state-metrics `20m/100m`, `64Mi/256Mi`; node-exporter `10m/100m`,
  `24Mi/64Mi`; Loki `50m/300m`, `128Mi/384Mi`; Alloy `20m/150m`, `64Mi/256Mi`;
  postgres-exporter `10m/100m`, `32Mi/128Mi`; Tempo `50m/300m`, `128Mi/384Mi`;
  OTel Collector `50m/300m`, `64Mi/256Mi`.
- Everything is ephemeral (`emptyDir`, no PVC): Prometheus 24h, Loki 48h, Tempo
  24h; Grafana SQLite DB and downloaded plugins are also ephemeral. `obs-down` /
  `obs-up` starts empty. Do not add recording rules or components without a
  budget check.

## Grafana hardening (do not undo)

Cold-start provisioning bug previously left Grafana with `"database": "failing"`
and missing dashboards because sidecars call the admin provisioning API with a
10s timeout while plugins install and SQLite is busy. In
`observability/kube-prometheus-stack-values.yaml`:

- sidecar `REQ_TIMEOUT: "120"`, `maxTotalRetries: 5`, `maxReadRetries: 1`
- distinct `env.HEALTH_PORT`: dashboards `8084`, datasources `8082`
- Grafana resources: requests `70m`/`192Mi`, limits `700m`/`640Mi`

On a cold start, Grafana installs bundled plugins and provisions files
sequentially: allow ~1-2 minutes (dashboards can 404 briefly; re-runs ~10-20s).
Check `kubectl logs -n observability deploy/obs-grafana -c grafana-sc-dashboard`
and `-c grafana-sc-datasources` for `POST ... reload: 200 OK`. If Grafana was
already wedged under old settings, delete the Grafana pod once after the values
are applied; never lower the timeout to "fix" slow cold starts.

## Tempo metrics-generator and Drilldown

Grafana Traces Drilldown (`grafana-exploretraces-app`) and Tempo datasource
plugin call Tempo TraceQL metrics (`| rate()`, `histogram_over_time`), which go
through `/api/metrics/query_range` and require the Tempo metrics-generator.
`observability/tempo-values.yaml` must keep:

```yaml
tempo:
  metricsGenerator:
    enabled: true
    processor:
      local_blocks:
        filter_server_spans: false
        flush_to_storage: false
    storage:
      path: /tmp/tempo
    traces_storage:
      path: /tmp/traces
  overrides:
    defaults:
      metrics_generator:
        processors:
          - local-blocks
```

- Chart mounts an `emptyDir` at `/tmp` when `enabled: true`; keep generator
  paths under `/tmp`. Ring registers automatically via memberlist (no extra
  ring config).
- `filter_server_spans: false` indexes all spans, not only server/parent spans;
  `flush_to_storage: false` is enough for recent (last ~30m) Drilldown queries
  because `complete_block_timeout` is 1h. Use `flush_to_storage: true` only if
  historical blocks are needed and storage path is writable/persistent.
- The chart renders `remote_write` to `http://prometheus.monitoring:9090/api/v1/write`
  by default. With only `local-blocks` there are no registry metrics, so no
  Prometheus remote-write receiver change is needed; do not add span-metrics /
  service-graphs just for Drilldown.
- Without this config Tempo returns
  `500 error querying generators in Querier.queryRangeRecent: error finding
  generators: empty ring`. Plain `/api/search` and `/api/traces/<id>` do not use
  the generator and stay healthy.
- `/status/ring` panicking (empty reply, `httpsnoop`/nil pointer in Tempo 2.9.0)
  is a separate status-handler bug; it persists even with the generator enabled
  and does not block TraceQL metrics or Drilldown. Document it as a known
  limitation; do not chase it as part of Drilldown incidents.
- After enabling/restarting, generate app traffic (`GET/POST /api/patients`) and
  wait ~20-30s for local blocks to fill before expecting non-empty series.

## Validation and troubleshooting

Required live checks after any observability change (see also
`.opencode/skills/observability-verification/SKILL.md`):

```bash
# Prometheus targets/rules/alerts (wait 60-90s after obs-up)
curl -s http://localhost:9090/api/v1/targets | jq '[.data.activeTargets[] | select(.health!="up")] | length'
curl -s http://localhost:9090/api/v1/rules   | jq '[.data.groups[].rules[] | select(.health!="ok")] | length'
curl -s http://localhost:9090/api/v1/alerts  | jq '.data.alerts | length'

# Grafana API (credentials from untracked .env)
set -a; . ./.env; set +a
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/health
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/datasources
curl -s -u "admin:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/dashboards/uid/patient-registration-overview

# Tempo search + TraceQL metrics (Drilldown shape)
START=$(( ($(date +%s) - 1800) ))000000000; END=$(( $(date +%s) ))000000000
curl -s 'http://localhost:3200/api/search?limit=5'
curl -s -G http://localhost:3200/api/metrics/query_range \
  --data-urlencode 'query={nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)' \
  --data-urlencode "start=$START" --data-urlencode "end=$END" --data-urlencode 'step=30s'

# Loki through Grafana proxy (uid loki) and OTel collector pod/metrics
kubectl get pods -n observability
```

Expected healthy state: 7 dashboards (23/15/9/9/16/18/21 panels), 3 datasources
(`prometheus`, `loki`, `tempo`), Prometheus 13/13 targets UP, 5 rules
`health=ok`, 0 alerts, all observability pods Running, memory <2 GB.

| Symptom | Cause | Fix |
|---|---|---|
| `Refusing to manage observability on context ...` or Tilt guard | Wrong/missing kubectl context or kind node/cluster down | Run `make dev-cluster` (restores missing kubeconfig via `kind export kubeconfig`, selects `kind-patient-registration`, validates Docker/node/cluster/Ready nodes); start Docker/`docker start patient-registration-control-plane` if prompted. |
| `make dev-up` says Tilt is already running on `:10350` | Existing Tilt for this repository is still active | Use the printed URL, or run `make dev-stop` (or Ctrl-C in Tilt) then `make dev-up`; a second instance is intentionally refused. |
| `make dev-up` says port `10350` is in use by another process | Foreign process occupies `TILT_PORT` | Error shows PID/command/cwd; free the port or use `TILT_PORT=<port> make dev-up`. `make dev-stop` refuses to kill non-Tilt or foreign-cwd processes. |
| `make dev-up`/`make dev-stop` says `lsof` missing | Port preflight requires `lsof` | Install `lsof` (preinstalled on macOS) or stop Tilt with Ctrl-C / use `TILT_PORT=<port>` where applicable. |
| Stale Tilt after `dev-destroy`/`obs-down` or `dev-up` fails before Tilt | Teardown/context ordering | `dev-down`/`dev-destroy` call `dev-stop` first; full reset: `make dev-stop` (optional), `make obs-down`, `make dev-down`/`dev-destroy`, then `make dev-up` (`dev-cluster` restores context/validates cluster). |
| Grafana `"database": "failing"`, 404 dashboards, sidecar timeout logs | Cold-start provisioning timeout/SQLite lock | Keep hardening values above; wait 1-2 min; if wedged, delete Grafana pod once and recheck sidecar `200 OK`. |
| Dashboards/datasources missing | Sidecar still syncing or ConfigMap labels wrong | Wait cold ~1-2 min; ConfigMaps need `grafana_dashboard: "1"` / `grafana_datasource: "1"`; check sidecar logs. |
| Drilldown Traces "No data", 500 `empty ring` / `error querying generators` | Tempo metrics-generator disabled or `local-blocks` override missing | Apply Tempo values above via `make obs-up`; traffic + wait 20-30s; retest `/api/metrics/query_range`. |
| `/status/ring` empty reply/panic in Tempo logs | Known Tempo 2.9.0 status-handler bug | Ignore for Drilldown; verify metrics query API instead. |
| Prometheus target `unknown`/down right after `obs-up` | ServiceMonitors/rules applied at end; Prometheus reload | Wait 60-90s; check ServiceMonitor label `release: obs` and service port name (`http`/`metrics`). |
| No traces in Tempo | App OTel disabled/wrong endpoint, collector/Tempo issue | Check `OTEL_*` in `patient-registration-config`, collector logs, Tempo `/ready`; generate `/api/patients` traffic. |
| No logs in Loki | `LOG_CHANNEL` not `stderr` or Alloy not tailing | Check app ConfigMap, `kubectl logs` of app, `kubectl logs -n observability ds/alloy`; query `{namespace="patient-registration"}`. |
| `make obs-urls` exited after pod restart | Script exits when any port-forward dies | Re-run `make obs-urls`; ensure ports 3000/9090/3200 are free. |
| `make obs-down` hangs / namespace terminating | Prometheus CR finalizer | Always run `make obs-down` (deletes Prometheus CR before uninstalling releases); inspect stuck finalizers if needed. |
| Memory near 2 GB | Extra workloads/plugins/retention | Check Prometheus memory query; remove heavy additions; keep ephemeral retention/budgets. |
| Test alert still firing after cleanup | `increase()` window (10-15m) | Wait out window; Alertmanager is disabled, alerts are Prometheus-only. |

## Clean-checkout verification

For stack/infra changes, validate from a fresh clone and fresh kind cluster
(commit everything first, clone, `kind delete cluster --name
patient-registration`, then `make dev-up` + `make obs-up`). Record evidence in
`docs/observability.md`: app `/up` 200, Grafana health/datasources/dashboards,
Prometheus targets/rules/alerts, Tempo search + TraceQL metrics, Loki query,
memory <2 GB, `make obs-up` idempotent, `make obs-down` leaves app intact.
Never claim a fix from static inspection alone; cite live commands/output.

## Safety rules

- Never commit `.env`, Secrets, tokens or local logs/artifacts. Use
  `make obs-secrets` / `make obs-up`; credentials stay untracked.
- Only operate on `kind-patient-registration`; no Ingress/TLS or external access
  is configured in dev.
- Leave the user's foreground `make dev-up` and `make obs-urls` shells running
  unless asked; after a rollout kills `obs-urls`, restart it. Use `make dev-stop`
  to stop this repo's Tilt safely on `TILT_PORT` (default `10350`); `make
  dev-down`/`make dev-destroy` call it automatically, and `make obs-down` does
  not stop Tilt.
- Single writer: coordinate before editing shared observability files; do not
  overwrite other agents' in-progress work.
