# Health & Verification

How to prove the Patient Registration stack is healthy and how to validate a
change against the live kind cluster before it ships. This page is a quick
map; the authoritative runbook is [docs/observability.md](../observability.md),
current verified state/decisions are in
[docs/agent-context.md](../agent-context.md), and the detailed procedures live
in the skills [observability-verification](../../.opencode/skills/observability-verification/SKILL.md)
and [observability-stack](../../.opencode/skills/observability-stack/SKILL.md).

[Home](README.md)

## Healthy baseline

Expected state with the local stack running (`kind-patient-registration`, app in
`patient-registration`, observability in `observability`):

| Check | Expected |
|---|---|
| Observability + app pods | All `Running`/`Ready` (migration Job `Completed`) |
| Prometheus targets | **13/13 UP**, 0 down, 0 unknown (after settle) |
| Prometheus alert rules | **5/5 `health=ok`**, `state=inactive`; **0 active alerts** |
| Grafana | `database: ok`; datasources `Prometheus`/`prometheus`, `Loki`/`loki`, `Tempo`/`tempo` |
| Grafana dashboards | 7 project dashboards: Stack Overview 23 panels, PostgreSQL 15, Logs 9, Traces 9, Golden Signals 16, Infrastructure 18, Observability 21 |
| Tempo | `/ready` 200; simple `/api/search` 200 with traces; TraceQL metrics (`rate()`, `histogram_over_time`) 200 with series |
| Loki | Grafana datasource proxy query 200 with streams |
| Memory | Observability namespace working set **< 2 GiB** (typically ~0.9-1.05 GiB) |

> Fresh `make obs-up` applies ServiceMonitors, rules and dashboards at the end:
> allow **~60-90s** for Prometheus targets/rules to leave `unknown`, and
> **~1-2.5 min** on a cold start for Grafana plugins/dashboards. Re-runs are
> idempotent (~7s) and should not restart pods.

## Health check commands

Port-forwards come from `make obs-urls` (Grafana `:3000`, Prometheus `:9090`,
Tempo `:3200`). Grafana credentials are generated in the untracked `.env`.

```bash
kubectl config current-context            # kind-patient-registration
kubectl get pods -n observability
kubectl get pods -n patient-registration

# Prometheus
curl -s http://localhost:9090/api/v1/targets \
  | jq -r '"total=\(.data.activeTargets|length) up=\([.data.activeTargets[]|select(.health=="up")]|length) down=\([.data.activeTargets[]|select(.health=="down")]|length) unknown=\([.data.activeTargets[]|select(.health=="unknown")]|length)"'
curl -s http://localhost:9090/api/v1/rules \
  | jq -r '.data.groups[] | .name as $g | .rules[] | "\($g)\t\(.name)\thealth=\(.health)\tstate=\(.state)"'
curl -s http://localhost:9090/api/v1/alerts | jq -r '"alerts=\(.data.alerts|length)"'

# Grafana (datasources, dashboards, panel counts)
set -a; . ./.env; set +a
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/health | jq
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/datasources \
  | jq -r '.[] | "\(.name)\t\(.type)\t\(.uid)"'
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" 'http://localhost:3000/api/search?type=dash-db' \
  | jq -r '.[] | "\(.uid)\t\(.title)"'

# Tempo: readiness, simple search, TraceQL metrics (Drilldown path)
curl -s -o /dev/null -w 'tempo_ready=%{http_code}\n' http://localhost:3200/ready
curl -s 'http://localhost:3200/api/search?limit=5' | jq '{traces:(.traces|length)}'
NOW=$(date +%s); START=$((NOW-1800))
curl -sS -o /tmp/traceql.json -w 'traceql_http=%{http_code}\n' -G \
  http://localhost:3200/api/metrics/query_range \
  --data-urlencode 'q={nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)' \
  --data-urlencode "start=$START" --data-urlencode "end=$NOW" --data-urlencode 'step=30s'
jq '{series:(.series|length), metrics:.metrics}' /tmp/traceql.json

# Loki through Grafana proxy
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" -G \
  'http://localhost:3000/api/datasources/proxy/uid/loki/loki/api/v1/query_range' \
  --data-urlencode 'query={namespace="patient-registration"} |= "trace_id"' \
  --data-urlencode 'limit=5' | jq '{status, streams:(.data.result|length)}'

# Memory budget (< 2048 MiB)
curl -s -G http://localhost:9090/api/v1/query --data-urlencode \
  'query=sum(container_memory_working_set_bytes{namespace="observability",container!="",container!="POD"})/1024/1024' \
  | jq -r '.data.result[0].value[1]'
```

Tempo health details: `kubectl logs -n observability tempo-0 --tail=400 | grep -ciE
'metrics-generator is not configured|empty ring|error querying generators'`
must be `0`; Prometheus must scrape
`tempo_metrics_generator_processor_local_blocks_spans_total` when the
metrics-generator is enabled. The `/status/ring` panic is a separate Tempo
2.9.0 status-handler bug and is not the Health signal for TraceQL metrics.

## Live verification workflow

Follow the full method in
[observability-verification](../../.opencode/skills/observability-verification/SKILL.md).

1. **Baseline before the change:** run the health checks above; record targets,
   rules, alerts, dashboards/panel counts, memory, and `make obs-up` run
   behavior (first upgrade vs idempotent re-run).
2. **Apply/commit scope:** if validating someone else's change, stay read-only.
   For stack changes run `make obs-up` (or targeted upgrade) and restart
   `make obs-urls` if a restart killed the port-forward. Wait the settle window
   before judging targets/rules/dashboards.
3. **Validate dashboard/guide expressions against live Prometheus:**
   - Extract every `panels[].targets[].expr` from the dashboard ConfigMaps
     (`observability/manifests/*dashboard-configmap.yaml`): the JSON lives under
     `data.<uid>.json: |`, dedent 4 spaces and parse. Validate JSON, unique uids,
     `grafana_dashboard: "1"` label and panel counts.
   - Run each expression as instant `/api/v1/query` and `/api/v1/query_range`
     over the last 1h (step 30s), and spot-check through Grafana's
     `/api/datasources/proxy/uid/prometheus/...` path. Every expression must
     return `status=success`; inspect series count/labels and panel meaning
     (title, unit, per-route/per-state grouping).
   - Extract every ` ```promql ` block from
     [docs/promql-queries.md](../promql-queries.md) and execute it the same way.
   - Classify empty results instead of treating emptiness as failure:
     - **Intentional empty in a healthy stack:** `Active Alerts`
       (`ALERTS{alertstate=~"firing|pending"}`), `Targets Down` (`up == 0`),
       5xx counters when no 5xx occurred, `ALERTS` count queries, waiting/OOM
       metrics with no affected containers, and
       `otelcol_exporter_send_failed_spans` before the first failure.
     - **Bug:** non-zero exit / `status=error` / unexpected empty where data
       should exist, unexpected extra series (e.g. `or vector(0)` on a labelled
       metric adds an empty-label `0` series; use `max(...) or vector(0)`), or
       ratio/grouping mismatch. Guard sparse display queries with
       `or vector(0)` and ratios with `clamp_min(denom, 1e-9)`.
   - Re-run the exact Drilldown TraceQL query
     `{nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)`
     directly and through the Grafana Tempo proxy; expect HTTP 200 with series
     after generating a request (`curl -s http://localhost:8000/api/patients`)
     and waiting ~20-30s.
4. **Regression checks:** Prometheus 13/13 targets, 5/5 rules, 0 alerts,
   Grafana dashboards/panel counts, Loki proxy, traces search/dashboard,
   observability memory <2 GiB, `make obs-up` idempotency, and existing
   hardening/resources intact.
5. **Report PASS/FAIL** concisely with commit hash, scope, concrete counts/HTTP
   codes, intentional empties called out, and any open issue with owner.
   Never PASS an untested check.

## Commit and release safety checklist

- [ ] `git status --short` clean after the author's commit; `HEAD` matches the
      claimed hash and note whether it is local or pushed (`origin/main`).
- [ ] `git show --stat --oneline <hash>` contains only intended files (no
      `.env`, logs, vendor/node_modules, rendered manifests or generated files).
- [ ] `git diff --check` is clean; targeted diff review of changed files.
- [ ] No real secrets in changed files (`GRAFANA_ADMIN_PASSWORD`, `DB_PASSWORD`,
      `APP_KEY`, etc.).
- [ ] Docs consistency via targeted grep: panel counts match manifests
      (23/15/9/9/16/18/21), settle timings match measured windows (~60-90s
      Prometheus, ~1-2.5 min cold Grafana), troubleshooting covers fixed issues,
      and `Makefile` `obs-up` applies every new manifest.
- [ ] Live change applied and verified: ConfigMap/dashboard in cluster matches
      commit, Grafana API shows expected panel count/query, exact queries
      return HTTP 200.
- [ ] Existing hardening untouched: Grafana `REQ_TIMEOUT=120`, sidecar health
      ports `8084`/`8082`, resources (`70m/700m`, `192Mi/640Mi`), memory budget
      <= 2 GB, Tempo `local-blocks` metrics-generator config.
- [ ] Temporary resources/namespaces/port-forwards cleaned up; no unowned
      background shells left behind.

Release gate: the reviewer checks the diff (not the whole docs), confirms live
Grafana/cluster state and memory, and pushes only after validator PASS + review
PASS. See [docs/agent-context.md](../agent-context.md) for decisions and
incident history.

## Clean-checkout verification summary

Verified from a fresh clone in a temporary directory with a new kind cluster:
`make dev-up` created the cluster/`.env`, built images and brought up the app
(~80s; `curl /up` 200). A first `make obs-up` exposed a Grafana cold-start
provisioning failure (`database: failing`, missing dashboards due to sidecar
10s timeouts/SQLite lock contention). After hardening in `5ead169`
(`REQ_TIMEOUT=120`, distinct `HEALTH_PORT`s, higher Grafana resources), a fresh
`make obs-down` + `make obs-up` succeeded: Grafana 3/3 healthy with `database:
ok`, 3 datasources, all project dashboards provisioned; Prometheus settled at
13/13 targets UP and 5 rules `health=ok`, 0 alerts; Tempo search and TraceQL
metrics work; Loki logs include `trace_id`; observability working set ~918 MiB
(within the 2 GB budget). Cold-start settling took ~60-90s for Prometheus
targets/rules and ~1-2.5 min for Grafana; re-runs are fast and idempotent. The
Tempo metrics-generator fix (`7a6b552`) was validated the same way with TraceQL
`| rate()`/`histogram_over_time` returning HTTP 200. Full evidence:
[docs/observability.md](../observability.md#verification-performed).

[Home](README.md)
