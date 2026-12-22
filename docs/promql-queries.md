# PromQL Query Guide

Ready-to-use PromQL queries for the local development stack
(`kind-patient-registration`). Each query below was executed against the live
Prometheus instance at `http://localhost:9090` on the observability stack
provisioned by `make obs-up`.

How to use them:

- Prometheus UI: open http://localhost:9090, paste a query into **Graph** or
  **Table** and adjust the time range.
- Grafana Explore: choose the `Prometheus` datasource (`uid: prometheus`).
- Panel editor: paste a query into a new panel on any dashboard.
- The operational dashboards that ship with this repository reuse these
  queries: **Patient Registration - Golden Signals & SLO**,
  **Patient Registration - Infrastructure & Capacity** and
  **Patient Registration - Observability Stack** (see
  [observability.md](observability.md)).

All application queries filter on the dev namespace
`namespace="patient-registration"`; the observability stack lives in
`namespace="observability"`. Database queries filter the application database
with `datname="patient_registration"`. Adjust those selectors if you reuse the
queries in another environment.

## Table of contents

- [Service health and golden signals (RED)](#service-health-and-golden-signals-red)
- [Queue and worker](#queue-and-worker)
- [Kubernetes workloads and migrations](#kubernetes-workloads-and-migrations)
- [Container and node capacity](#container-and-node-capacity)
- [PostgreSQL](#postgresql)
- [Traces: OpenTelemetry Collector and Tempo](#traces-opentelemetry-collector-and-tempo)
- [Observability stack self-monitoring and alerts](#observability-stack-self-monitoring-and-alerts)
- [PromQL patterns and gotchas](#promql-patterns-and-gotchas)

## Service health and golden signals (RED)

The Laravel backend exposes HTTP metrics through `GET /metrics` on the
`patient-registration-backend` target (scraped every 30s). Routes are templated
(`api/patients`, `storage/{path}`, `unmatched`); `/metrics`, `/up` and `/health`
are excluded.

Request rate (req/s):

```promql
sum(rate(laravel_http_requests_total[5m])) or vector(0)
```

Request rate by route, method and status:

```promql
sum by (route, method, status) (rate(laravel_http_requests_total[5m]))
```

Request rate by status code (useful for a stacked status-code panel):

```promql
sum by (status) (rate(laravel_http_requests_total[5m]))
```

5xx request rate (req/s):

```promql
sum(rate(laravel_http_requests_total{status=~"5.."}[5m])) or vector(0)
```

5xx error ratio (percentage of all HTTP responses):

```promql
100 * (sum(rate(laravel_http_requests_total{status=~"5.."}[5m])) or vector(0)) / clamp_min(sum(rate(laravel_http_requests_total[5m])), 1e-9)
```

4xx error ratio (percentage of all HTTP responses):

```promql
100 * (sum(rate(laravel_http_requests_total{status=~"4.."}[5m])) or vector(0)) / clamp_min(sum(rate(laravel_http_requests_total[5m])), 1e-9)
```

Availability over the last 5 minutes (100% means no 5xx):

```promql
(1 - (sum(rate(laravel_http_requests_total{status=~"5.."}[5m])) or vector(0)) / clamp_min(sum(rate(laravel_http_requests_total[5m])), 1e-9)) * 100
```

Availability over the last hour:

```promql
(1 - (sum(rate(laravel_http_requests_total{status=~"5.."}[1h])) or vector(0)) / clamp_min(sum(rate(laravel_http_requests_total[1h])), 1e-9)) * 100
```

5xx error ratio by route, reporting `0` for routes that have traffic but no
5xx responses:

```promql
(100 * sum by (route) (rate(laravel_http_requests_total{status=~"5.."}[5m])) / clamp_min(sum by (route) (rate(laravel_http_requests_total[5m])), 1e-9)) or (0 * sum by (route) (rate(laravel_http_requests_total[5m])))
```

5xx responses in the last 5 minutes (counter form):

```promql
sum(increase(laravel_http_requests_total{status=~"5.."}[5m])) or vector(0)
```

Average HTTP request duration across all routes, in milliseconds:

```promql
((sum(rate(laravel_http_request_duration_seconds_sum[5m])) / clamp_min(sum(rate(laravel_http_request_duration_seconds_count[5m])), 1e-9)) * 1000) or vector(0)
```

Average HTTP request duration by route, in milliseconds:

```promql
1000 * sum by (route) (rate(laravel_http_request_duration_seconds_sum[5m])) / clamp_min(sum by (route) (rate(laravel_http_request_duration_seconds_count[5m])), 1e-9)
```

Five slowest routes by average duration, in milliseconds:

```promql
topk(5, 1000 * sum by (route) (rate(laravel_http_request_duration_seconds_sum[5m])) / clamp_min(sum by (route) (rate(laravel_http_request_duration_seconds_count[5m])), 1e-9))
```

Backend scrape target health (1 = Prometheus can scrape `/metrics`):

```promql
up{job="patient-registration-backend"}
```

> **Note:** The Laravel HTTP request duration metric is a summary
> (`laravel_http_request_duration_seconds_sum` and `_count`, no buckets).
> Only averages are available; `histogram_quantile` / p95 / p99 queries are
> intentionally absent because there is no histogram data.

## Queue and worker

Laravel exposes queue gauges and counters in the same `/metrics` payload.
`laravel_queue_jobs_processed_total` and `laravel_queue_jobs_failed_total`
also carry a `connection="sync", queue="sync"` series; filter
`connection="database"` when you want only the worker queue.

Current queue backlog:

```promql
sum(laravel_queue_depth{connection="database", queue="default"}) or vector(0)
```

Queue depth by connection and queue:

```promql
sum by (connection, queue) (laravel_queue_depth)
```

Rows in the `failed_jobs` table (cumulative gauge until retried/cleared):

```promql
sum(laravel_queue_failed_jobs) or vector(0)
```

Jobs processed per second by the database queue:

```promql
sum(rate(laravel_queue_jobs_processed_total{connection="database"}[5m])) or vector(0)
```

Jobs failed per second by the database queue:

```promql
sum(rate(laravel_queue_jobs_failed_total{connection="database"}[5m])) or vector(0)
```

Queue failure ratio (failed / (processed + failed)):

```promql
sum(rate(laravel_queue_jobs_failed_total{connection="database"}[5m])) / clamp_min(sum(rate(laravel_queue_jobs_processed_total{connection="database"}[5m])) + sum(rate(laravel_queue_jobs_failed_total{connection="database"}[5m])), 1e-9)
```

Jobs processed in the last 5 minutes:

```promql
sum(increase(laravel_queue_jobs_processed_total{connection="database"}[5m])) or vector(0)
```

Jobs failed in the last 5 minutes:

```promql
sum(increase(laravel_queue_jobs_failed_total{connection="database"}[5m])) or vector(0)
```

Stuck queue alert (backlog waiting while nothing is being processed; returns no
rows when the queue is healthy or empty):

```promql
(sum(laravel_queue_depth{connection="database"}) > 0) and on() (sum(rate(laravel_queue_jobs_processed_total{connection="database"}[5m])) == 0)
```

## Kubernetes workloads and migrations

Pod readiness in the application namespace:

```promql
sum(kube_pod_status_ready{namespace="patient-registration", condition="true"})
```

Active pods that are not Ready (Running or Pending; completed migration pods
are excluded so a finished Job does not look unhealthy):

```promql
count((kube_pod_status_ready{namespace="patient-registration", condition="true"} == 0) and on(pod) (kube_pod_status_phase{namespace="patient-registration", phase=~"Running|Pending"} == 1)) or vector(0)
```

Pod count by phase (only the active phase per pod):

```promql
sum by (phase) (kube_pod_status_phase{namespace="patient-registration", phase=~"Pending|Running|Failed|Succeeded|Unknown"} == 1)
```

Deployment availability ratio (percentage of desired replicas available):

```promql
100 * kube_deployment_status_replicas_available{namespace="patient-registration"} / clamp_min(kube_deployment_spec_replicas{namespace="patient-registration"}, 1)
```

Deployments that are underprovisioned:

```promql
count(kube_deployment_status_replicas_available{namespace="patient-registration"} < kube_deployment_spec_replicas{namespace="patient-registration"}) or vector(0)
```

Available replicas per Deployment:

```promql
sum by (deployment) (kube_deployment_status_replicas_available{namespace="patient-registration"})
```

Desired replicas per Deployment:

```promql
sum by (deployment) (kube_deployment_spec_replicas{namespace="patient-registration"})
```

Container restarts per pod in the last 15 minutes:

```promql
sum by (pod) (increase(kube_pod_container_status_restarts_total{namespace="patient-registration"}[15m]))
```

Container restarts per pod in the last hour:

```promql
sum by (pod) (increase(kube_pod_container_status_restarts_total{namespace="patient-registration"}[1h]))
```

Total container restarts in the application namespace over the last hour:

```promql
sum(increase(kube_pod_container_status_restarts_total{namespace="patient-registration"}[1h])) or vector(0)
```

Containers in CrashLoopBackOff (series appear only while a container is
waiting, so this returns `0` in normal operation):

```promql
sum(kube_pod_container_status_waiting_reason{namespace="patient-registration", reason="CrashLoopBackOff"} > 0) or vector(0)
```

Any waiting containers and their reasons (empty when no container is waiting):

```promql
sum by (pod, container, reason) (kube_pod_container_status_waiting_reason{namespace="patient-registration"} > 0)
```

Containers currently terminated with OOMKilled (empty when no container is
currently terminated for that reason; the kube-state-metrics series reflects
current container state, so use `container_oom_events_total` below for
historical OOM counters):

```promql
sum by (pod, container) (kube_pod_container_status_terminated_reason{namespace="patient-registration", reason="OOMKilled"} > 0)
```

Failed migration Job:

```promql
max(kube_job_status_failed{namespace="patient-registration", job_name=~"patient-registration-migrate-.*"}) or vector(0)
```

Successful migration Job:

```promql
max(kube_job_status_succeeded{namespace="patient-registration", job_name=~"patient-registration-migrate-.*"}) or vector(0)
```

Migration Job duration in seconds:

```promql
max(kube_job_status_completion_time{namespace="patient-registration", job_name=~"patient-registration-migrate-.*"} - kube_job_status_start_time{namespace="patient-registration", job_name=~"patient-registration-migrate-.*"})
```

PVCs not in the Bound phase:

```promql
count(kube_persistentvolumeclaim_status_phase{namespace="patient-registration", phase!="Bound"} == 1) or vector(0)
```

PVC phase per claim (Bound/Pending/Lost):

```promql
sum by (persistentvolumeclaim, phase) (kube_persistentvolumeclaim_status_phase{namespace="patient-registration"} == 1)
```

Total requested PVC storage in bytes:

```promql
sum(kube_persistentvolumeclaim_resource_requests_storage_bytes{namespace="patient-registration"})
```

## Container and node capacity

CPU cores used by the application namespace:

```promql
sum(rate(container_cpu_usage_seconds_total{namespace="patient-registration", container!="", container!="POD"}[5m]))
```

CPU cores used per pod:

```promql
sum by (pod) (rate(container_cpu_usage_seconds_total{namespace="patient-registration", container!="", container!="POD"}[5m]))
```

Memory working set of the application namespace in bytes:

```promql
sum(container_memory_working_set_bytes{namespace="patient-registration", container!="", container!="POD"})
```

Memory working set per pod in bytes:

```promql
sum by (pod) (container_memory_working_set_bytes{namespace="patient-registration", container!="", container!="POD"})
```

Pod memory working set as a percentage of the configured container memory
limit:

```promql
100 * sum by (pod) (container_memory_working_set_bytes{namespace="patient-registration", container!="", container!="POD"}) / clamp_min(sum by (pod) (kube_pod_container_resource_limits{namespace="patient-registration", resource="memory"}), 1)
```

CPU throttling percentage per pod:

```promql
100 * sum by (pod) (rate(container_cpu_cfs_throttled_periods_total{namespace="patient-registration", container!="", container!="POD"}[5m])) / clamp_min(sum by (pod) (rate(container_cpu_cfs_periods_total{namespace="patient-registration", container!="", container!="POD"}[5m])), 1e-9)
```

Container OOM events in the last hour:

```promql
sum by (pod, container) (increase(container_oom_events_total{namespace="patient-registration"}[1h]))
```

Node CPU utilization percentage:

```promql
100 - (avg(rate(node_cpu_seconds_total{mode="idle"}[5m])) * 100)
```

Node load average (1 minute):

```promql
node_load1
```

Node memory utilization percentage (per node):

```promql
100 * (1 - avg by (instance) (node_memory_MemAvailable_bytes / node_memory_MemTotal_bytes))
```

Node `/var` filesystem used percentage (kind has no `/` mountpoint; `/var` is
the ext4 volume to watch):

```promql
100 * (1 - node_filesystem_avail_bytes{mountpoint="/var",fstype!~"tmpfs|overlay"} / node_filesystem_size_bytes{mountpoint="/var",fstype!~"tmpfs|overlay"})
```

Node disk read throughput (bytes/s):

```promql
sum(rate(node_disk_read_bytes_total[5m]))
```

Node disk write throughput (bytes/s):

```promql
sum(rate(node_disk_written_bytes_total[5m]))
```

Node network receive throughput (bytes/s, excluding loopback):

```promql
sum(rate(node_network_receive_bytes_total{device!="lo"}[5m]))
```

Node network transmit throughput (bytes/s, excluding loopback):

```promql
sum(rate(node_network_transmit_bytes_total{device!="lo"}[5m]))
```

Observability namespace memory working set in bytes (same series used for the
2 GiB budget):

```promql
sum(container_memory_working_set_bytes{namespace="observability", container!="", container!="POD"})
```

Observability namespace memory working set by pod, in MiB:

```promql
sum by (pod) (container_memory_working_set_bytes{namespace="observability", container!="", container!="POD"}) / 1024 / 1024
```

Observability namespace CPU cores:

```promql
sum(rate(container_cpu_usage_seconds_total{namespace="observability", container!="", container!="POD"}[5m]))
```

## PostgreSQL

Database-scoped exporter metrics are filtered to the application database
with `datname="patient_registration"`; exporter-level metrics such as `pg_up`
and `pg_exporter_*` do not carry `datname`.

PostgreSQL reachable:

```promql
pg_up
```

Postgres exporter last scrape error (0 = healthy):

```promql
pg_exporter_last_scrape_error
```

Postgres exporter last scrape duration in seconds:

```promql
pg_exporter_last_scrape_duration_seconds
```

Connections by state:

```promql
sum by (state) (pg_stat_activity_count{datname="patient_registration"})
```

Connections as a percentage of `max_connections`:

```promql
100 * sum(pg_stat_activity_count{datname="patient_registration"}) / scalar(max(pg_settings_max_connections))
```

Idle-in-transaction connections (both normal and aborted):

```promql
sum by (state) (pg_stat_activity_count{datname="patient_registration", state=~"idle in transaction|idle in transaction \\(aborted\\)"})
```

Longest transaction duration per state in seconds:

```promql
max by (state) (pg_stat_activity_max_tx_duration{datname="patient_registration"})
```

Transactions committed per second:

```promql
sum(rate(pg_stat_database_xact_commit{datname="patient_registration"}[5m]))
```

Transactions rolled back per second:

```promql
sum(rate(pg_stat_database_xact_rollback{datname="patient_registration"}[5m]))
```

Deadlocks in the last 5 minutes:

```promql
sum(increase(pg_stat_database_deadlocks{datname="patient_registration"}[5m])) or vector(0)
```

Cache hit ratio percentage:

```promql
100 * sum(rate(pg_stat_database_blks_hit{datname="patient_registration"}[5m])) / clamp_min(sum(rate(pg_stat_database_blks_hit{datname="patient_registration"}[5m])) + sum(rate(pg_stat_database_blks_read{datname="patient_registration"}[5m])), 1e-9)
```

Locks by mode:

```promql
sum by (mode) (pg_locks_count{datname="patient_registration"})
```

Temp files created in the last 5 minutes (spill to disk):

```promql
sum(increase(pg_stat_database_temp_files{datname="patient_registration"}[5m])) or vector(0)
```

Temp bytes written in the last 5 minutes:

```promql
sum(increase(pg_stat_database_temp_bytes{datname="patient_registration"}[5m])) or vector(0)
```

Application database size in bytes:

```promql
pg_database_size_bytes{datname="patient_registration"}
```

WAL size in bytes:

```promql
pg_wal_size_bytes
```

Backends connected to the application database:

```promql
sum(pg_stat_database_numbackends{datname="patient_registration"})
```

Dead tuples per table:

```promql
sum by (schemaname, relname) (pg_stat_user_tables_n_dead_tup)
```

Live tuples per table:

```promql
sum by (schemaname, relname) (pg_stat_user_tables_n_live_tup)
```

Database conflicts:

```promql
sum(pg_stat_database_conflicts{datname="patient_registration"})
```

## Traces: OpenTelemetry Collector and Tempo

Spans accepted by the OpenTelemetry Collector per second:

```promql
sum(rate(otelcol_receiver_accepted_spans[5m]))
```

Spans exported to Tempo per second:

```promql
sum(rate(otelcol_exporter_sent_spans{exporter="otlp_grpc"}[5m]))
```

Spans refused by the Collector receiver per second:

```promql
sum(rate(otelcol_receiver_refused_spans[5m])) or vector(0)
```

Spans failed by the Collector receiver per second:

```promql
sum(rate(otelcol_receiver_failed_spans[5m])) or vector(0)
```

Span exports failed per second:

```promql
sum(rate(otelcol_exporter_send_failed_spans{exporter="otlp_grpc"}[5m])) or vector(0)
```

Span export failures in the last 5 minutes:

```promql
sum(increase(otelcol_exporter_send_failed_spans{exporter="otlp_grpc"}[5m])) or vector(0)
```

Exporter queue utilization percentage:

```promql
100 * sum(otelcol_exporter_queue_size) / clamp_min(sum(otelcol_exporter_queue_capacity), 1)
```

Average processor batch size (spans per batch):

```promql
sum(rate(otelcol_processor_batch_batch_send_size_sum[5m])) / clamp_min(sum(rate(otelcol_processor_batch_batch_send_size_count[5m])), 1e-9)
```

Exporter in-flight requests:

```promql
sum(otelcol_exporter_in_flight_requests)
```

Tempo spans received per second:

```promql
sum(rate(tempo_distributor_spans_received_total[5m]))
```

Tempo traces created per second:

```promql
sum(rate(tempo_ingester_traces_created_total[5m]))
```

Tempo discarded spans in the last 5 minutes:

```promql
sum(increase(tempo_discarded_spans_total[5m])) or vector(0)
```

Tempo live traces in the ingester:

```promql
sum(tempo_ingester_live_traces)
```

Tempo ingester flush queue length:

```promql
sum(tempo_ingester_flush_queue_length)
```

Tempo failed flushes in the last 5 minutes:

```promql
sum(increase(tempo_ingester_failed_flushes_total[5m])) or vector(0)
```

Tempo query-frontend queue length:

```promql
sum(tempo_query_frontend_queue_length)
```

Tempo query-frontend queries per second:

```promql
sum(rate(tempo_query_frontend_queries_total[5m]))
```

Tempo receiver refused spans per second:

```promql
sum(rate(tempo_receiver_refused_spans[5m])) or vector(0)
```

## Observability stack self-monitoring and alerts

Scrape targets reporting up (13 in the local dev stack):

```promql
sum(up) or vector(0)
```

Scrape targets reporting down:

```promql
count(up == 0) or vector(0)
```

Minimum `up` per Prometheus scrape job (1 = all targets of the job are up):

```promql
min by (job) (up)
```

List of down targets and their labels:

```promql
up == 0
```

Prometheus readiness:

```promql
min(prometheus_ready)
```

Prometheus last configuration reload succeeded (1 = OK):

```promql
min(prometheus_config_last_reload_successful) or vector(0)
```

Age in seconds of the newest rule group evaluation (should stay close to the
30s evaluation interval):

```promql
time() - max(prometheus_rule_group_last_evaluation_timestamp_seconds)
```

Last rule group evaluation duration in seconds:

```promql
max(prometheus_rule_group_last_duration_seconds)
```

Rule evaluation failures per second:

```promql
sum(rate(prometheus_rule_evaluation_failures_total[5m])) or vector(0)
```

Prometheus TSDB head series count:

```promql
prometheus_tsdb_head_series
```

Prometheus WAL size in bytes:

```promql
prometheus_tsdb_wal_storage_size_bytes
```

Prometheus persisted blocks size in bytes (stays 0 until the first compaction
within the 24h retention window):

```promql
prometheus_tsdb_storage_blocks_bytes
```

Samples appended to the TSDB per second:

```promql
sum(rate(prometheus_tsdb_head_samples_appended_total[5m]))
```

TSDB compaction failures per second:

```promql
sum(rate(prometheus_tsdb_compactions_failed_total[5m])) or vector(0)
```

TSDB WAL write failures per second:

```promql
sum(rate(prometheus_tsdb_wal_writes_failed_total[5m])) or vector(0)
```

Active PromQL queries in the engine:

```promql
prometheus_engine_queries
```

Average PromQL engine query duration in seconds:

```promql
sum(rate(prometheus_engine_query_duration_seconds_sum[1m])) / clamp_min(sum(rate(prometheus_engine_query_duration_seconds_count[1m])), 1e-9)
```

Observability pod readiness per pod (1 = Ready):

```promql
min by (pod) (kube_pod_status_ready{namespace="observability", condition="true"})
```

Observability pods that are not Ready (Running or Pending only):

```promql
count((kube_pod_status_ready{namespace="observability", condition="true"} == 0) and on(pod) (kube_pod_status_phase{namespace="observability", phase=~"Running|Pending"} == 1)) or vector(0)
```

Scrape health of individual observability components:

```promql
up{job="obs-grafana"}
```

```promql
up{job="postgres-exporter-prometheus-postgres-exporter"}
```

```promql
up{job="otel-collector"}
```

```promql
up{job="tempo"}
```

Firing Prometheus alerts:

```promql
count(ALERTS{alertstate="firing"}) or vector(0)
```

Pending Prometheus alerts:

```promql
count(ALERTS{alertstate="pending"}) or vector(0)
```

Firing and pending alerts with all labels (empty when there are no active
alerts):

```promql
ALERTS{alertstate=~"firing|pending"}
```

Alert counts by alert name, severity and state:

```promql
sum by (alertname, severity, alertstate) (ALERTS)
```

## PromQL patterns and gotchas

Use `or vector(0)` for metrics that may have no series yet. Examples: no 5xx
responses so far, no failed queue jobs, no active alerts, or
`otelcol_exporter_send_failed_spans` before the first export failure:

```promql
sum(rate(laravel_http_requests_total{status=~"5.."}[5m])) or vector(0)
```

`or vector(0)` on a metric with labels (not aggregated to `{}`) adds an extra
`{}` series with value `0` in addition to the real series, because `or` matches
by label set. Aggregate first when you need a single value, for example
`max(pg_up) or vector(0)` instead of `pg_up or vector(0)`.

Use `clamp_min(denominator, 1e-9)` for ratios and averages. When there is no
traffic the numerator and denominator are both 0, and `0 / 0` produces `NaN`.
(`or vector(0)` does not replace a `NaN` sample, only a missing series.)

Binary operators match series by their full label set. `pg_settings_max_connections`
has different labels than `pg_stat_activity_count`, so
`sum(pg_stat_activity_count{datname="patient_registration"}) / pg_settings_max_connections`
returns nothing. Use `scalar(max(...))` (or aggregate both sides consistently):

```promql
100 * sum(pg_stat_activity_count{datname="patient_registration"}) / scalar(max(pg_settings_max_connections))
```

The Laravel HTTP duration metric is a summary (`_sum` / `_count`), not a
histogram: use `sum / count` for averages and do not expect
`histogram_quantile` or true percentiles.

Queue counters include both `connection="database", queue="default"` (the worker
queue) and `connection="sync", queue="sync"` (synchronous dispatch). Filter
`connection="database"` when investigating the queue worker.

`kube_pod_status_ready{..., condition="true"} == 0` also matches finished
migration Job pods (their Ready condition stays false after completion). Join
with `kube_pod_status_phase` and keep only `Running|Pending` pods to count
unhealthy active pods without false positives.

In the local kind cluster there is no node root filesystem mountpoint `/`; use
`mountpoint="/var"` and exclude `tmpfs` and `overlay` filesystems. Kubelet
volume usage metrics are also unavailable in kind, so PVC status and requested
storage come from kube-state-metrics instead.

Loki and Alloy are not scraped by Prometheus (they have no ServiceMonitor), so
there are no `loki_*` or `alloy_*` metrics. Use the Loki datasource for log
queries and `kube_pod_status_ready{namespace="observability"}` for their pod
health.

OpenTelemetry Collector span counters do not have a `_total` suffix in this
stack (`otelcol_receiver_accepted_spans`, `otelcol_exporter_sent_spans`, and
so on). `otelcol_exporter_send_failed_spans` is only created after the first
export failure; guard it with `or vector(0)`.

Prometheus scrape duration series
(`prometheus_target_scrape_duration_seconds_sum`/`_count`) are present in this
dev Prometheus build but remain at `0`, so the guide intentionally omits a
scrape-duration query.
