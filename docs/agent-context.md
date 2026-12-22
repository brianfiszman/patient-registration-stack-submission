# Agent Context & Project Memory

Durable memory for the Patient Registration stack repository. It records the
current verified state, decisions, incidents and known issues so agents do not
need to re-discover them from chat or repeat old mistakes. It complements, but
does not duplicate, the detailed runbooks in `docs/observability.md`,
`docs/promql-queries.md` and `docs/kubernetes-dev.md`.

**Update protocol:** update this file after a milestone, incident, architectural
decision or backlog change. Keep entries dated and commit-referenced; link to
docs/skills instead of copying long procedures. If a lesson is reusable during
work, also add it to the matching skill under `.opencode/skills/` or AGENTS.md.
Human-facing navigation, local URLs/dashboards and runbooks live in the
GitHub Wiki:
[`patient-registration-stack-submission/wiki`](https://github.com/brianfiszman/patient-registration-stack-submission/wiki)
(separate wiki Git repository, not committed under `docs/`).

## Snapshot — 2026-12-21

- **Repository:** `patient-registration-stack` (origin:
  `brianfiszman/patient-registration-stack-submission`), main branch.
- **Latest verified commit:** `7a6b552` *Enable Tempo metrics generator for
  TraceQL metrics* (plus agent memory/skills docs in the follow-up commit).
- **Application:** Laravel 13 + queue worker, React 19 + Vite, PostgreSQL 17.
  Vendored in `backend/` and `frontend/` via Git subtree from their standalone
  repositories.
- **Running local environment:** kind cluster `patient-registration` with Tilt
  dev stack (`patient-registration` namespace) and observability stack
  (`observability` namespace). Do not assume it is running in a new session;
  check `kubectl config current-context`, `kubectl get pods -A`, or start with
  `make dev-up` / `make obs-up`.
- **Observability baseline:** Prometheus 13/13 targets UP, 5/5 rules
  `health=ok`, 0 alerts; Grafana healthy (`database: ok`) with datasources
  Prometheus/Loki/Tempo and 7 dashboards (panels 23/15/9/9/16/18/21); Loki query
  OK; Tempo trace search OK and TraceQL metrics (`| rate()`,
  `histogram_over_time`) HTTP 200 with data direct and via Grafana proxy;
  observability working set ~1.0 GiB (budget <= 2 GB).
- **Backlog:** GitHub Project #9 **Patient Registration: Stack Backlog** —
  https://github.com/users/brianfiszman/projects/9. Existing completed history:
  Project #7 (Kubernetes Dev Environment) and Project #8 (Observability).

## Commit timeline / milestones

| Commit | Milestone |
|---|---|
| `21de8eb` | Kubernetes dev environment with Helm chart, Tilt hot reload and Make targets |
| `e0a5447` | TCP readiness/liveness probe for PostgreSQL |
| `c6c2ee1` | Opt-in observability stack: Prometheus, Grafana, app dashboard, `make obs-*` |
| `9305f67` | Logs observability: stderr logging, Loki, Alloy, logs dashboard |
| `7b17ce7` | Alert rules, postgres-exporter + dashboard, Laravel `/metrics` endpoint |
| `372fc18` | OpenTelemetry tracing: OTel Collector, Tempo, traces dashboard, trace/log correlation |
| `5ead169` | Hardened Grafana cold-start provisioning (sidecar timeouts/ports, resources) |
| `c245b74` | Observability runbook + clean-checkout verification evidence |
| `989ffc5` | 3 operational dashboards (Golden Signals & SLO, Infrastructure & Capacity, Observability Stack) + `docs/promql-queries.md` |
| `7a6b552` | Tempo metrics-generator (`local-blocks`) for TraceQL metrics / Grafana Traces Drilldown |
| this docs commit | Agent memory (`docs/agent-context.md`), skills (`.opencode/skills/`), AGENTS.md updates and GH backlog project #9 |

## Decisions

1. **App code lives upstream.** `backend/` and `frontend/` are Git subtrees;
   make app changes in the standalone repos and sync with `make sync`. Stack
   repo owns Compose, kind/Tilt, Helm chart, observability, docs, skills and
   agent memory.
2. **Two dev entrypoints.** Docker Compose (`make install/up/check`) for the
   simple stack; kind + Tilt (`make dev-up`) for hot reload. Tilt and `make obs-*`
   guard the Kubernetes context (`kind-patient-registration`); do not bypass it.
3. **Observability is opt-in and isolated.** Dedicated `observability`
   namespace; `make obs-down` must never touch app Deployments, PVCs or the
   migration Job. Storage is ephemeral (`emptyDir`) in dev with short retention
   (Loki 48h, Tempo 24h) and a <= 2 GB memory budget including traces.
4. **Grafana provisioning hardening is intentional.** Keep sidecar
   `REQ_TIMEOUT=120`, distinct `HEALTH_PORT`s (`8084`/`8082`) and Grafana
   requests `70m`/`192Mi`, limits `700m`/`640Mi` (commit `5ead169`). They fix
   cold-start SQLite/plugin lock contention and sidecar 10s timeout failures.
   Do not revert without reproducing the cold-start failure.
5. **Dashboards and queries are code + documented.** Each Grafana dashboard is a
   ConfigMap labeled `grafana_dashboard: "1"` registered explicitly in
   `Makefile` `obs-up`; `docs/observability.md` tracks scope/runbook and
   `docs/promql-queries.md` is the prebuilt query guide. Every expression is
   validated against live Prometheus/Grafana (empty tables like Active Alerts /
   Targets Down are intentional when healthy).
6. **Tempo metrics-generator uses only `local-blocks`.** Step 7a6b552 enables
   `tempo.metricsGenerator.enabled: true` with
   `processor.local_blocks.filter_server_spans: false`,
   `flush_to_storage: false`, storage `/tmp/tempo`, traces storage `/tmp/traces`,
   and override `metrics_generator.processors: [local-blocks]`. This supports
   TraceQL metrics / Grafana Traces Drilldown without adding remote-write to
   Prometheus or extra components, staying within the memory budget.
7. **Agent coordination and memory are part of the repo.** Root `AGENTS.md` +
   `docs/agent-context.md` + skills under `.opencode/skills/` are durable
   context. Human-facing navigation, URLs, dashboards and runbooks live in the
   **GitHub Wiki**
   (https://github.com/brianfiszman/patient-registration-stack-submission/wiki),
   which is its own Git repository (`patient-registration-stack-submission.wiki.git`);
   keep wiki content there, not duplicated under `docs/`. Parallel agents
   use single-writer per file, a read-only live validator, and a release gate
   that reviews and pushes. Follow-ups go into GitHub Project #9 with problem +
   acceptance criteria.

8. **Dev lifecycle is guarded and idempotent.** `make dev-cluster` restores/
   selects `kind-patient-registration` and validates Docker, the kind node,
   cluster reachability and Ready nodes. `make dev-up` preflights `TILT_PORT`
   (default `10350`): an existing Tilt for this repo prints its URL and exits 0;
   a foreign listener fails with PID/command/cwd and suggests `TILT_PORT=<port>`.
   `make dev-stop` stops only this repo's Tilt (`TERM` then `KILL`, port-free
   check), and `make dev-down`/`make dev-destroy` depend on it. Verified live
   2026-12-21: already-running, stop, no-op stop, foreign-process refusal,
   `dev-down` with Tilt alive (workloads removed, PVCs kept) and context
   selection.

## Incidents and reusable lessons

- **Grafana cold start `database: failing` / missing dashboards (`5ead169`)**:
  sidecar provisioning calls exceeded the 10s timeout while Grafana installed
  plugins and wrote SQLite; calls were cancelled mid-transaction. Fixed with
  `REQ_TIMEOUT=120`, distinct sidecar health ports, and slightly higher Grafana
  resources. After a cold `make obs-up`, wait ~60-90s for Prometheus
  targets/rules and ~1-2.5 min for Grafana dashboards; on re-runs sidecars need
  ~10-20s.
- **Empty "5xx" panel / misleading `or vector(0)`**:
  `sum(increase(...{status=~"5.."}[5m]))` returned no data when there were no 5xx
  responses; fixed with `or vector(0)`. Gotcha: `or vector(0)` on a metric with
  labels (not aggregated to `{}`) adds a second zero series; aggregate first,
  e.g. `max(pg_up) or vector(0)`. See `observability-dashboards` skill.
- **Grafana Traces Drilldown `empty ring` (`7a6b552`)**: missing
  `metricsGenerator.enabled` left Tempo's generator ring empty; TraceQL
  `| rate()` / `histogram_over_time` returned 500 while simple trace search
  worked. Fixed with `local-blocks` config above. Verify the exact Drilldown
  query returns 200 with series after generating traffic. A separate Tempo 2.9.0
  `/status/ring` handler panic remains (status endpoint only).
- **Tempo pod restart kills `make obs-urls`**: `port-forward.sh` watches all
  three port-forwards and exits if any dies. After Tempo restarts (e.g.,
  `make obs-up` config change), re-run `make obs-urls` or wait for it to be
  restarted before UI validation.
- **Context hygiene for agents**: avoid re-reading the full ~35 KB
  `docs/observability.md` or ~24 KB `docs/promql-queries.md`; use targeted
  `grep`/`sed`/diffs and reference this memory file. Keep handoff reports short
  (commit hash, files, evidence, pending) and remove temp namespaces/pods.

## Known issues and limitations

- Tempo 2.9.0 `/status/ring` status handler panics (nil pointer); unrelated to
  TraceQL metrics/Drilldown and tracked as backlog.
- `make obs-urls` exits entirely when one port-forward dies (e.g., after a Tempo
  pod restart); it does not auto-restart individual forwards.
- Observability storage is ephemeral: `make obs-down`/`obs-up` loses Prometheus
  TSDB, Loki logs, Tempo traces and Grafana state; cold provisioning is slow
  because Grafana reinstalls plugins. Retention: Loki 48h, Tempo 24h.
- Tracing is a lightweight manual OTLP exporter (HTTP requests, SQL queries and
  queue jobs only; no frontend/browser spans, errors may drop spans, SQL text
  truncated to 500 chars without bindings).
- Container logs are lines; multi-line PHP stack traces can split and `trace_id`
  may appear on a separate line.
- Laravel `/metrics` uses a dev-only file-backed store on the shared PVC, is
  unauthenticated in dev, and counters reset if storage is wiped. Backend
  subtree changes must also be mirrored upstream.
- kubelet volume usage metrics are unavailable in local kind; PVC panels rely on
  kube-state-metrics bound status/requested capacity.
- Single-node kind only: no HA, Ingress/TLS or external secret manager.
- Alertmanager/external notifications disabled; alert tests using `increase()`
  can stay active for their 10-15 minute window after removing test resources.

## Validation baseline (see skills for commands)

- `make obs-up` idempotent (re-run ~7s; first install/cold can take longer).
- Prometheus: 13/13 targets UP, 5/5 alert rules `health=ok`, 0 active alerts.
- Grafana: `/api/health` `database: ok`; datasources Prometheus (`prometheus`),
  Loki (`loki`), Tempo (`tempo`); 7 dashboards with panel counts
  23/15/9/9/16/18/21.
- Tempo: `/api/search` returns traces; `/api/metrics/query_range` with
  `{nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)`
  returns HTTP 200 with series/data (also through Grafana proxy); logs show no
  `empty ring` / `metrics-generator is not configured`.
- Loki: datasource proxy query for `{namespace="patient-registration"}` works.
- Memory: `sum(container_memory_working_set_bytes{namespace="observability",container!="",container!="POD"})`

  `/1024/1024` < 2048 MiB.
- Clean checkout: clone repo, `make dev-up`, `make obs-up`, `make obs-urls`; verify
  `/up`, `/api/patients`, `/metrics`, Grafana dashboards, traces (backend+worker),
  Loki logs, alerts, lifecycle `obs-down`/`obs-up`. See `docs/observability.md`
  "Verification performed" and `docs/kubernetes-dev.md`.

## Backlog — GitHub Project #9

Project: **Patient Registration: Stack Backlog** —
https://github.com/users/brianfiszman/projects/9 (fields: Status, Priority P1-P3,
Area: Observability / Dev Environment / App Subtrees / Agent Docs & DX / CI & Testing).

Track new work as GitHub issues and add them to the project with Area/Priority.
Update this section with issue numbers when adding/removing items. Current items:

| Issue | Priority | Area | Summary |
|---|---|---|---|
| [#1](https://github.com/brianfiszman/patient-registration-stack-submission/issues/1) | P1 | Observability | Add `make obs-verify` read-only live smoke check |
| [#2](https://github.com/brianfiszman/patient-registration-stack-submission/issues/2) | P2 | CI & Testing | Offline observability manifest/docs consistency check |
| [#3](https://github.com/brianfiszman/patient-registration-stack-submission/issues/3) | P2 | Observability | Dashboard/PromQL guide expressions live contract test |
| [#4](https://github.com/brianfiszman/patient-registration-stack-submission/issues/4) | P2 | Observability | Tempo metrics-generator visibility and pipeline alerts |
| [#5](https://github.com/brianfiszman/patient-registration-stack-submission/issues/5) | P3 | Observability | Tempo `/status/ring` panic and cold-start readiness regression |
| [#6](https://github.com/brianfiszman/patient-registration-stack-submission/issues/6) | P2 | Dev Environment | Make `make obs-urls` resilient to port-forward restarts |
| [#7](https://github.com/brianfiszman/patient-registration-stack-submission/issues/7) | P2 | CI & Testing | GitHub Actions CI for quality gates and offline checks |
| [#8](https://github.com/brianfiszman/patient-registration-stack-submission/issues/8) | P1 | App Subtrees | Sync vendored backend/frontend subtrees with upstream main |

Check the project for the authoritative live list and update this table when
issues are added or closed.
