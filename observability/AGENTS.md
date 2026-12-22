# AGENTS.md — observability/

Guidance for agents editing `observability/` in `patient-registration-stack`.
Read the repo root `AGENTS.md` and the relevant skill before changing anything.

## Scope and source of truth

`observability/` contains the opt-in dev stack (namespace `observability` on
kind cluster `kind-patient-registration`). It must stay separate from the app
namespace `patient-registration`; `make obs-down` deletes only the observability
namespace.

| Path | Owns |
|---|---|
| `observability/kube-prometheus-stack-values.yaml` | kube-prometheus-stack (`obs`) values: Prometheus, Grafana, kube-state-metrics, node-exporter, operator; Alertmanager/defaultRules disabled; Grafana hardening and resources. |
| `observability/loki-values.yaml`, `alloy-values.yaml` | Loki `SingleBinary` (ephemeral `emptyDir`, 48h) and Alloy DaemonSet log tailing. |
| `observability/postgres-exporter-values.yaml` | Prometheus postgres-exporter and its ServiceMonitor. |
| `observability/tempo-values.yaml` | Tempo single binary, trace storage, metrics-generator `local-blocks` for TraceQL metrics/Drilldown. |
| `observability/otel-collector-values.yaml` | OTel Collector OTLP receivers, traces pipeline, Tempo exporter, self-metrics ServiceMonitor. |
| `observability/port-forward.sh` | Foreground port-forwards for Grafana/Prometheus/Tempo. |
| `observability/manifests/*` | PrometheusRule, ServiceMonitors, Loki/Tempo datasource ConfigMaps, dashboard ConfigMaps, alert rules. Every manifest must be applied by `make obs-up`. |
| `Makefile` (`obs-*` targets) | Only installation/lifecycle entrypoint; pins chart versions, creates secrets from untracked `.env`, applies manifests. |
| `docs/observability.md`, `docs/promql-queries.md`, `README.md` | Architecture, runbook, verification evidence, prebuilt queries; update when behavior or dashboards change. |

Pinned versions and component details are in `.opencode/skills/observability-stack/SKILL.md`.

## Working rules

- **Single writer / coordination**: only one agent edits `observability/` (and
  its docs) at a time. Do not overwrite another agent's in-progress files or
  touch unrelated files. Do not push concurrently; whoever owns the release
  gate pushes after review.
- **Register manifests**: every new or changed file in `observability/manifests/`
  must be applied in the `obs-up` target of `Makefile` (before the final echo),
  in an idempotent `kubectl apply -f ... >/dev/null` line. `make obs-down`
  removes the namespace, so no cleanup entry is needed.
- **Dashboards/datasources**: see
  `.opencode/skills/observability-dashboards/SKILL.md` for ConfigMap labels
  (`grafana_dashboard: "1"` / `grafana_datasource: "1"`), data keys, UIDs, panel
  counts, PromQL gotchas and query validation. Keep dashboard panel counts
  consistent between manifests, `docs/observability.md`, and README if
  mentioned.
- **Preserve hardening** in `kube-prometheus-stack-values.yaml`: sidecar
  `REQ_TIMEOUT: "120"`, `HEALTH_PORT` `8084`/`8082`, Grafana resources
  `70m/700m` CPU and `192Mi/640Mi` memory. These prevent the cold-start
  provisioning bug. Do not weaken timeouts/resources or disable sidecar reload
  without a measured reason and live validation.
- **Preserve Tempo metrics-generator**: keep `metricsGenerator.enabled: true`,
  `local_blocks` (`filter_server_spans: false`, `flush_to_storage: false`),
  `/tmp/tempo` + `/tmp/traces` paths and
  `overrides.defaults.metrics_generator.processors: [local-blocks]`. Removing
  them breaks Grafana Traces Drilldown with `empty ring`. `/status/ring` panic
  is a known separate Tempo 2.9.0 status-handler bug.
- **Respect budget/storage**: observability total must stay under **2 GB**
  (currently ~0.9-1.1 GiB). Everything is ephemeral (`emptyDir`, no PVC);
  Prometheus 24h, Loki 48h, Tempo 24h retention. Avoid adding components,
  recording rules or oversized dashboards without a memory check.
- **No credentials in Git**: `.env` is untracked; `make dev-secrets` /
  `make obs-secrets` generate `APP_KEY` and Grafana credentials;
  `obs-up` creates `grafana-admin` and `postgres-exporter-datasource` Secrets.
  Never print/commit secrets, `kubeconfig` data, logs or temp artifacts.
- **Context guard**: `make obs-*` refuses any context except
  `kind-patient-registration`. Do not bypass it or apply observability
  manifests to another cluster.
- **Do not disrupt the user**: leave running `make dev-up` / `make obs-urls`
  shells alone unless the task requires a change; after a pod rollout kills
  `obs-urls`, restart it (`make obs-urls`). Avoid `make obs-down` while others
  are using the cluster unless required for verification.
- **Commits/docs**: English only; concise conventional commits; keep diffs
  scoped to `observability/` plus the directly related docs. Do not commit or
  push when another agent/PM owns the release unless explicitly assigned.

## Required validation (do not skip)

After changing `observability/` files, reconcile and validate against the live
cluster (see `.opencode/skills/observability-verification/SKILL.md`):

1. `git diff --check`; confirm only intended files changed and no secrets or
   artifacts. Validate YAML/JSON (`kubectl apply --dry-run=server` or
   `--dry-run=client`).
2. Run `make obs-up` (and re-run to prove idempotency; warm run ~7s, no pod
   restarts if unchanged). For Tempo/Grafana config changes the first run
   restarts that pod; allow for port-forward loss and restart `make obs-urls`.
3. Wait ~60-90s after `obs-up` for Prometheus discovery/rules evaluation.
   Confirm Prometheus 13/13 targets UP, 5 rules `health=ok`, 0 alerts.
4. Grafana API: `/api/health` reports `database: ok`; 3 datasources
   (`prometheus`, `loki`, `tempo`); all 7 dashboards load with expected panel
   counts 23/15/9/9/16/18/21; Loki/Tempo datasource proxies return 200.
5. Tempo: `/ready` 200, `/api/search` + `/api/traces/<id>` work; TraceQL
   metrics `/api/metrics/query_range` with `rate()` returns 200 with
   `series`/`metrics` after generating traffic and waiting ~20-30s (direct and
   via Grafana proxy uid `tempo`). Check Tempo logs for no `empty ring` /
   `metrics-generator is not configured`.
6. Pods all Running with 0 restarts; observability memory query < 2048 MiB;
   Grafana hardening values still present.
7. For stack/infra changes, verify from a fresh clone/clean kind cluster and
   record evidence in `docs/observability.md` (verification section).

## Docs updates

- Update `docs/observability.md` for scope/decision tables, commands, alert
  rules, dashboards/panel counts, limitations, troubleshooting and verification
  evidence.
- Update `docs/promql-queries.md` when adding metrics, dashboards or reusable
  PromQL queries; keep it validated against live Prometheus.
- Keep `README.md` links/summary accurate for user-facing changes.

## Skills

- `.opencode/skills/observability-stack/SKILL.md` — operations, architecture,
  hardening, Tempo metrics-generator, troubleshooting.
- `.opencode/skills/observability-dashboards/SKILL.md` — dashboard ConfigMap
  conventions, PromQL/TraceQL rules, query validation.
- `.opencode/skills/observability-verification/SKILL.md` — evidence checklist
  and clean-checkout verification workflow.
- `.opencode/skills/patient-registration-stack/SKILL.md` — master repo guide.
