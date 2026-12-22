---
name: observability-verification
description: >
  Read-only live verification playbook for the Patient Registration observability
  stack (Prometheus, Grafana, Loki, Tempo, OTel Collector, postgres-exporter) on
  kind-patient-registration. Use whenever asked to validate, verify, review, or
  sign off an observability change, dashboard/ConfigMap, PromQL or TraceQL query,
  alert rule, tempo-values.yaml or metrics-generator change, or to give a PASS/FAIL
  on a commit touching observability/ or docs/observability.md; also for clean
  checkout checks, incident fixes (empty ring, TraceQL metrics, 5xx panels), and
  before pushing observability changes.
---

# Observability Verification

Verified method for validating the observability stack live. Default mode is
**read-only**: do not edit repo files, do not commit/push; report evidence.

## Ground rules

- Verify the running cluster and APIs, not only manifests.
- Distinguish **expected empty** from **broken/error** (see False zeros below).
- Do not claim PASS from `make obs-up` alone; query Prometheus, Grafana and Tempo.
- Do not print or commit `.env` secrets (`GRAFANA_ADMIN_PASSWORD`).
- Respect single-writer ownership: only the assigned author edits files.
- A `make obs-up` run may restart Grafana/Tempo; C's `make obs-urls`
  port-forward dies when a forwarded pod disappears. Restart `make obs-urls` or
  use fresh local port-forwards (`kubectl port-forward ...`).
- Settle times: fresh `make obs-up` applies ServiceMonitors/PrometheusRules/
  dashboards at the end; allow **~60-90s** for Prometheus targets/rules to stop
  being `unknown`/empty and **~1-2 min** for Grafana provisioning on a cold
  start. Do not fail before these windows; re-query after waiting.
  Re-run `make obs-up` is idempotent ~7s; a Tempo values change restarts tempo-0
  (~50s on first upgrade).

## 1. Baseline health (run before and after)

```bash
kubectl config current-context                    # expect kind-patient-registration
kubectl get pods -n observability                 # all Running/Ready (or Completed verifier)
kubectl get pods -n patient-registration

# Prometheus API (via make obs-urls, default localhost:9090)
curl -s http://localhost:9090/api/v1/targets | jq -r '"total=\(.data.activeTargets|length) up=\([.data.activeTargets[]|select(.health=="up")]|length) down=\([.data.activeTargets[]|select(.health=="down")]|length) unknown=\([.data.activeTargets[]|select(.health=="unknown")]|length)"'
# Expected after settle: total=13 up=13 down=0 unknown=0 (jobs: kubelet x3,
# kube-state-metrics, node-exporter, obs-grafana, operator, prometheus x2,
# postgres-exporter, patient-registration-backend, tempo, otel-collector).

curl -s http://localhost:9090/api/v1/rules | jq -r '.data.groups[] | .name as $g | .rules[] | "\($g)\t\(.name)\thealth=\(.health)\tstate=\(.state)"'
# Expected: 5 rules in patient-registration.dev, health=ok, state=inactive.

curl -s http://localhost:9090/api/v1/alerts | jq -r '"alerts=\(.data.alerts|length)"'   # expect 0
```

```bash
# Grafana health, datasources and dashboards (credentials in untracked .env)
set -a; . ./.env; set +a
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/health | jq
# Expect {"database":"ok","version":"13.4.0",...}

curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" http://localhost:3000/api/datasources \
  | jq -r '.[] | "\(.name)\t\(.type)\t\(.uid)"'
# Expect Prometheus/prometheus, Loki/loki, Tempo/tempo.

curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" 'http://localhost:3000/api/search?type=dash-db' \
  | jq -r '.[] | "\(.uid)\t\(.title)"'
# Project dashboards + panel counts: Stack Overview 23, PostgreSQL 15,
# Logs 9, Traces 9, Golden Signals 16, Infrastructure 18, Observability 21.
# Confirm counts via /api/dashboards/uid/<uid> -> .dashboard.panels | length
# (and ensure the 7 project dashboards are present; ignore Helm defaults).
```

```bash
# Loki reachable through Grafana datasource proxy (expect 200 with streams/result)
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" -G \
  'http://localhost:3000/api/datasources/proxy/uid/loki/loki/api/v1/query_range' \
  --data-urlencode 'query={namespace="patient-registration"} |= "trace_id"' \
  --data-urlencode 'limit=5' | jq '{status, n:(.data.result|length)}'

# Observability memory budget (<2 GiB; typical 0.9-1.05 GiB):
curl -s -G http://localhost:9090/api/v1/query --data-urlencode \
  'query=sum(container_memory_working_set_bytes{namespace="observability",container!="",container!="POD"})/1024/1024' \
  | jq -r '.data.result[0].value[1]'
```

`make obs-up` validation: run twice; first upgrade may restart changed pods, second
must be idempotent/fast and must not restart workloads. Report durations and pod
restart counts.

## 2. Dashboard and PromQL validation

### Extract PromQL expressions from ConfigMaps

Dashboard JSON lives as a YAML block scalar under `data.<uid>.json: |` indented
4 spaces. Dedent and parse as JSON; collect `panels[].targets[].expr` and compare
panel titles/descriptions/units.

```python
import json, re, textwrap, glob
for f in glob.glob('observability/manifests/*dashboard-configmap.yaml'):
    txt = open(f).read()
    m = re.search(r'^data:\s*\n\s+([\w.-]+\.json):\s*\|\s*\n(.*)', txt, re.S | re.M)
    if not m:
        continue
    d = json.loads(textwrap.dedent(m.group(2)))
    print(f, d.get('uid'), d.get('title'), len(d.get('panels', [])))
    for p in d['panels']:
        for t in p.get('targets', []):
            if t.get('expr'):
                print(p['title'], '|', t['expr'])
```

Also validate: dashboard uids unique, `schemaVersion` consistent (39), metadata
labels `grafana_dashboard: "1"`, ConfigMap applied in cluster
(`kubectl get cm -n observability -l grafana_dashboard=1`), and Grafana API
shows the new panel counts (sidecar reload waits ~10-20s, cold start 1-2 min).

### Execute every expression live

Use both instant and 1h range queries. Any HTTP/parse error or `status!=success`
is a FAIL; empty must be classified intentionally-empty or bug.

```bash
# Instant check (quickest)
curl -s -G http://localhost:9090/api/v1/query \
  --data-urlencode 'query=<EXPR>' \
  | jq '{status, n:(.data.result|length), err:.error}'

# Range check 1h, 30s step
NOW=$(date +%s); START=$((NOW-3600))
curl -s -G http://localhost:9090/api/v1/query_range \
  --data-urlencode 'query=<EXPR>' \
  --data-urlencode "start=$START" --data-urlencode "end=$NOW" \
  --data-urlencode 'step=30s' | jq '{status, n:(.data.result|length), err:.error}'

# Same via Grafana Prometheus datasource proxy
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" -G \
  'http://localhost:3000/api/datasources/proxy/uid/prometheus/api/v1/query_range' \
  --data-urlencode 'query=<EXPR>' \
  --data-urlencode "start=$START" --data-urlencode "end=$NOW" --data-urlencode 'step=30s'
```

For alert rules: evaluate each rule's `expr` with `/api/v1/query`; confirm the
base metric exists and selectors match real kube-state-metrics labels; check all
rules `health=ok`; expected firing alerts = 0. Do not create temporary resources
for validation unless the task explicitly authorizes it.

For docs/query guides (`docs/promql-queries.md`): extract every ```promql block
and run it the same way; report count OK vs intentional empty and flag code
blocks with errors.

### Expected series and semantic checks

- Do not only check `status=success`; inspect series count and sample labels to
  catch accidental extra series (e.g. a labelled metric `or vector(0)` returns
  the metric **plus** an extra `{} = 0` series). Use `max(metric) or vector(0)`
  for labelled metrics when a fallback 0 is intended.
- Verify panel title/description matches query semantics: e.g. "per state"
  needs `max by (state)`, "by route" needs `sum by (route)`, panel unit matches
  output (% vs 0-1, bytes vs MiB, ms vs s).
- Binary operators match full label sets; mismatched labels silently return
  empty. Use `scalar(...)`, `on(...)`/`group_left`, or `clamp_min(denom, 1e-9)`
  and verify result is not empty when data exists.
- Validate one panel occurrence after A applies changes: Grafana dashboard JSON
  version/expr updated and live query result matches (e.g. `max(pg_up) or
  vector(0)` -> one series value 1).

## 3. False zeros, expected empties and metric traps

- **Intentional empty tables**: Observability dashboard `Active Alerts`
  (`ALERTS{alertstate=~"firing|pending"}`) and `Targets Down` (`up == 0`) are
  empty when healthy. That is PASS.
- Sparse series that legitimately do not exist yet in calm: 5xx counters
  (`laravel_http_requests_total{status=~"5.."}`) when no 5xx; `ALERTS`; queue
  failed metrics; `kube_pod_container_status_waiting_reason` when no waiting
  containers; `kube_pod_container_status_terminated_reason{reason="OOMKilled"}`;
  `otelcol_exporter_send_failed_spans` until first failure; stuck-queue alert
  query. Guard display queries with `or vector(0)` and, for ratios, in the
  numerator too. Distinguish these from broken queries by checking the base
  metric exists and the query returns success.
- **OTel Collector metric names have no `_total` suffix** in this stack
  (`otelcol_receiver_accepted_spans`, `otelcol_exporter_sent_spans`,
  `otelcol_receiver_refused_spans`, `otelcol_receiver_failed_spans`). Labels
  include `exporter="otlp_grpc"`, `receiver="otlp"`, `transport="http"`.
- **Laravel**: duration is a summary (`_sum`/`_count`), no buckets ->
  `histogram_quantile`/p95 impossible, use sum/count averages. Routes are
  templated (`api/patients`, `storage/{path}`, `unmatched`). Queue counters
  include `connection="database",queue="default"` and `connection="sync"`.
- **Postgres exporter**: filter `datname="patient_registration"`; global metrics
  (`pg_up`, `pg_settings_max_connections`, `pg_wal_size_bytes`,
  `pg_exporter_*`) have no `datname`. `pg_settings_max_connections` label set
  differs from `pg_stat_activity_count` -> combine with `scalar(max(...))`.
  Missing `/etc/postgres_exporter.yml` log warning is benign.
- **Postgres `pg_up or vector(0)` bug precedent**: use `max(pg_up) or vector(0)`
  when the metric has labels, otherwise duplicate `{}` zero series.
- **cAdvisor/kubelet**: always filter
  `namespace="patient-registration", container!="", container!="POD"`.
  Container CPU includes `cpu="total"`.
- **node-exporter in kind**: no root `/` mountpoint; use `mountpoint="/var"`
  with `fstype!~"tmpfs|overlay"`. Kubelet volume usage metrics are unavailable
  in kind -> use `kube_pod_status_phase`/PVC metrics from kube-state-metrics.
- **Not scraped**: Loki and Alloy have no ServiceMonitor -> no `loki_*`/`alloy_*`
  in Prometheus. Control-plane/DNS/etcd/scheduler/proxy targets are disabled in
  kube-prometheus-stack values. Do not expect them.
- **`or vector(0)` with labelled LHS** preserves extra RHS series; aggregate
  with `max/sum/count` and verify series count.
- Settle-time `unknown` targets/rules right after `make obs-up` are not failures;
  wait ~60-90s and re-query.

## 4. Traces and Tempo validation

Preconditions in `observability/tempo-values.yaml` for TraceQL metrics /
Grafana Traces Drilldown:
`tempo.metricsGenerator.enabled: true`, `processor.local_blocks` (usually
`filter_server_spans: false`, `flush_to_storage: false` for recent queries),
`storage.path: /tmp/tempo`, `traces_storage.path: /tmp/traces`, and
`tempo.overrides.defaults.metrics_generator.processors: [local-blocks]`.
Chart mounts `emptyDir` at `/tmp`; single-binary memberlist ring populates
automatically when enabled.

Generate traffic first (e.g. `curl -s http://localhost:8000/api/patients` or a
POST `/api/patients`), then wait ~20-30s for spans to reach Tempo.

```bash
# Readiness and logs
curl -s -o /dev/null -w 'tempo_ready=%{http_code}\n' http://localhost:3200/ready   # 200
kubectl logs -n observability tempo-0 --tail=400 2>&1 \
  | grep -ciE 'metrics-generator is not configured|empty ring|error querying generators'   # expect 0

# Simple search still works (does not use metrics-generator)
curl -s 'http://localhost:3200/api/search?limit=5' | jq '{traces:(.traces|length)}'   # expect >0

# Trace detail (use a traceID from search)
curl -s 'http://localhost:3200/api/traces/<TRACE_ID>' | jq '.batches | length'

# TraceQL metrics / Drilldown recent query (must be HTTP 200, series>=1 with traffic)
NOW=$(date +%s); START=$((NOW-1800))
curl -sS -o /tmp/traceql.json -w 'HTTP %{http_code}\n' -G \
  http://localhost:3200/api/metrics/query_range \
  --data-urlencode 'q={nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)' \
  --data-urlencode "start=$START" --data-urlencode "end=$NOW" --data-urlencode 'step=30s'
jq '{series:(.series|length), metrics:.metrics}' /tmp/traceql.json
# Expect HTTP 200, series=1 (patient-registration-backend), metrics.completedJobs=1;
# 500 "error finding generators: empty ring" means metrics generator is disabled/unregistered.

curl -sS -o /tmp/traceql-hist.json -w 'hist HTTP %{http_code}\n' -G \
  http://localhost:3200/api/metrics/query_range \
  --data-urlencode 'q={nestedSetParent<0 && true} | histogram_over_time(duration) with (sample=true)' \
  --data-urlencode "start=$START" --data-urlencode "end=$NOW" --data-urlencode 'step=75s'

# Same through Grafana Tempo datasource proxy (what Drilldown uses; expect 200/series)
curl -s -u "$GRAFANA_ADMIN_USER:$GRAFANA_ADMIN_PASSWORD" -G \
  'http://localhost:3000/api/datasources/proxy/uid/tempo/api/metrics/query_range' \
  --data-urlencode 'q={nestedSetParent<0 && true && resource.service.name != nil} | rate() by(resource.service.name)' \
  --data-urlencode "start=$START" --data-urlencode "end=$NOW" --data-urlencode 'step=30s' \
  | jq '{series:(.series|length), metrics:.metrics}'
```

Verify Prometheus scrapes generator metrics after enabling:
`curl -s -G http://localhost:9090/api/v1/query --data-urlencode
'query=tempo_metrics_generator_processor_local_blocks_spans_total'` must return
series (val > 0 after traffic). If empty/TraceQL 500, check logs for
`metrics-generator is not configured` and confirm config keys rendered in
`kubectl get cm tempo -n observability -o jsonpath='{.data.tempo\.yaml}'`.

Notes:
- `/status/ring` panicking with `httpsnoop` nil pointer (empty reply) is a
  separate Tempo 2.9.0 status-handler bug; it reproduces even when TraceQL
  metrics works. Do not use `/status/ring` as the only health signal and do not
  treat it as the `empty ring` root cause.
- Distinguish simple trace search (works without metrics-generator) from
  TraceQL metrics queries (`| rate()`, `histogram_over_time`), which require a
  populated metrics-generator ring.
- Config-only diagnosis can be validated safely via `helm template` (chart
  1.24.4 / Tempo 2.9.0), `tempo -config.verify=true` in a throwaway namespace,
  and a temp Tempo pod query; delete the temp namespace afterwards.

## 5. Commit safety checks (read-only)

```bash
git status --short                 # must be clean after author commit
git log --oneline -3
git show --stat --oneline <hash>   # only expected files; no .env/logs/vendor/node_modules/artifacts
git diff --check                   # whitespace/conflict markers: no output
git show <hash> -- <file>          # targeted diff review; do not re-read whole docs
grep -nE 'GRAFANA_ADMIN_PASSWORD|DB_PASSWORD|APP_KEY|secret' <changed files>   # no real secrets
```

Check docs consistency with targeted greps: panel counts in
`docs/observability.md` match manifest panel counts (23/15/9/9/16/18/21),
timings match measured settle windows (~60-90s Prometheus targets/rules,
~1-2 min cold-start Grafana), troubleshooting/troubleshooting rows exist for
fixed issues, and Makefile `obs-up` applies every new manifest. Confirm HEAD vs
`origin/main` and clearly state whether the commit is local-only/unpushed. For
a live change verify ConfigMap in cluster equals committed manifest and Grafana
API shows updated panel count/expr.

## 6. PASS/FAIL report format

Keep release-gate reports concise (<=12-15 lines), evidence-based, no raw dumps:

```text
PASS — B (validator) on commit <hash>
- Scope: <files>; working tree clean; HEAD=<hash> (local/unpushed or pushed).
- Prometheus: 13/13 targets UP, 5/5 rules health=ok/inactive, 0 alerts.
- Dashboards/PromQL: <N>/<M> exprs success, <E> intentional empty (<names>); <fixed check>.
- Tempo/TraceQL (if relevant): search 200 traces=<n>; rate() 200 series=<n> completedJobs=1; logs 0 empty-ring/not-configured.
- Grafana: database ok; dashboards/panel counts <list>; Loki proxy 200.
- Memory observability <X> MiB (<2048).
- No open issues; C may review/push.
```

For FAIL: state exact file/expr/command, expected vs actual (HTTP code,
`status`, series labels), whether it is a regression or pre-existing, and who
must fix it. Never mark PASS on a missing check; explicitly call out intentional
empties and any deferred/untested checks.
