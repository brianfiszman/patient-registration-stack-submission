# Quick Links

[Home](README.md) · All endpoints below run locally from `make dev-up` and
`make obs-urls` as described in [Operations & troubleshooting](operations-and-troubleshooting.md).
Grafana credentials are generated into the untracked `.env` file
(`GRAFANA_ADMIN_USER` / `GRAFANA_ADMIN_PASSWORD`); never commit or paste them.

## Local application

| Service | URL / address |
|---|---|
| Frontend (Vite dev server) | http://localhost:5173 |
| Backend API | http://localhost:8000 |
| Backend health | http://localhost:8000/up |
| Patients API | http://localhost:8000/api/patients |
| Laravel metrics | http://localhost:8000/metrics |
| PostgreSQL (host port) | `localhost:5434` — DB `patient_registration`, credentials in `.env` |
| Tilt UI | http://localhost:10350 |

## Observability stack

| Service | URL |
|---|---|
| Grafana | http://localhost:3000 |
| Grafana Explore | http://localhost:3000/explore |
| Grafana Drilldown (Traces) | Open http://localhost:3000 → menu **Drilldown → Traces** |
| Prometheus | http://localhost:9090 |
| Prometheus targets | http://localhost:9090/targets |
| Prometheus rules | http://localhost:9090/rules |
| Prometheus alerts | http://localhost:9090/alerts |
| Prometheus graph | http://localhost:9090/graph |
| Tempo ready | http://localhost:3200/ready |
| Tempo trace search API | http://localhost:3200/api/search?limit=5 |
| Loki | Via Grafana Explore (datasource `loki`) or `http://localhost:3000/api/datasources/proxy/uid/loki/...` |

### Grafana dashboards

| Dashboard | Panels | URL |
|---|---:|---|
| Patient Registration - Stack Overview | 23 | http://localhost:3000/d/patient-registration-overview |
| Patient Registration - PostgreSQL | 15 | http://localhost:3000/d/patient-registration-postgres |
| Patient Registration - Logs | 9 | http://localhost:3000/d/patient-registration-logs |
| Patient Registration - Traces | 9 | http://localhost:3000/d/patient-registration-traces |
| Patient Registration - Golden Signals & SLO | 16 | http://localhost:3000/d/patient-registration-golden-signals |
| Patient Registration - Infrastructure & Capacity | 18 | http://localhost:3000/d/patient-registration-infrastructure |
| Patient Registration - Observability Stack | 21 | http://localhost:3000/d/patient-registration-observability |

Datasource UIDs: `prometheus`, `loki`, `tempo`.

### Useful Grafana / API URLs

- Grafana health: http://localhost:3000/api/health
- Grafana datasources: http://localhost:3000/api/datasources
- Grafana Prometheus proxy: `http://localhost:3000/api/datasources/proxy/uid/prometheus/api/v1/query`
- Grafana Tempo proxy: `http://localhost:3000/api/datasources/proxy/uid/tempo/...`
- Grafana Loki proxy: `http://localhost:3000/api/datasources/proxy/uid/loki/loki/api/v1/query_range`
- Tempo TraceQL metrics:
  `http://localhost:3200/api/metrics/query_range?q=%7BnestedSetParent%3C0%20%26%26%20true%20%26%26%20resource.service.name%20!%3D%20nil%7D%20%7C%20rate()%20by(resource.service.name)&start=...&end=...&step=30s`
  (Grafana Drilldown builds this automatically; see [Grafana & PromQL](grafana-and-promql.md).)

## GitHub

| Resource | URL |
|---|---|
| Stack repository | https://github.com/brianfiszman/patient-registration-stack-submission |
| Issues | https://github.com/brianfiszman/patient-registration-stack-submission/issues |
| Project #9 — Stack Backlog | https://github.com/users/brianfiszman/projects/9 |
| Project #8 — Observability (historical) | https://github.com/users/brianfiszman/projects/8 |
| Project #7 — Kubernetes Dev Environment (historical) | https://github.com/users/brianfiszman/projects/7 |
| Standalone backend repo | https://github.com/brianfiszman/patient-registration-backend |
| Standalone frontend repo | https://github.com/brianfiszman/patient-registration-frontend |

Current backlog issues: see [Backlog & projects](backlog-and-projects.md).

## Documentation and skills in this repo

| Document | Link |
|---|---|
| Repo README | [README.md](../../README.md) |
| Observability runbook | [docs/observability.md](../observability.md) |
| PromQL query guide | [docs/promql-queries.md](../promql-queries.md) |
| Kubernetes dev environment | [docs/kubernetes-dev.md](../kubernetes-dev.md) |
| Agent context / project memory | [docs/agent-context.md](../agent-context.md) |
| Root agent guidance | [AGENTS.md](../../AGENTS.md) |
| Observability agent rules | [observability/AGENTS.md](../../observability/AGENTS.md) |
| Master stack skill | [.opencode/skills/patient-registration-stack/SKILL.md](../../.opencode/skills/patient-registration-stack/SKILL.md) |
| Observability ops skill | [.opencode/skills/observability-stack/SKILL.md](../../.opencode/skills/observability-stack/SKILL.md) |
| Dashboards/PromQL skill | [.opencode/skills/observability-dashboards/SKILL.md](../../.opencode/skills/observability-dashboards/SKILL.md) |
| Verification skill | [.opencode/skills/observability-verification/SKILL.md](../../.opencode/skills/observability-verification/SKILL.md) |

Standalone app repos also publish `AGENTS.md` and skills under
`.opencode/skills/patient-registration-{backend,frontend}/SKILL.md`.

## Upstream references

- Tempo TraceQL metrics (queries): https://grafana.com/docs/tempo/v2.9.x/metrics-from-traces/metrics-queries/
- Tempo `local-blocks` / TraceQL metrics configuration: https://grafana.com/docs/tempo/v2.9.x/metrics-from-traces/metrics-queries/configure-traceql-metrics/
- Grafana Traces Drilldown docs: https://grafana.com/docs/grafana/latest/explore/simplified-exploration/traces/
