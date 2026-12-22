# Backlog & Projects

[Home](README.md)

Follow-ups are tracked as GitHub issues in the stack repository and organized
in GitHub Projects. Detailed project memory and reasoning live in
[docs/agent-context.md](../agent-context.md).

## Active project — #9 Patient Registration: Stack Backlog

- URL: https://github.com/users/brianfiszman/projects/9
- Fields: `Status` (Todo / In Progress / Done), `Priority` (P1 / P2 / P3),
  `Area` (Observability / Dev Environment / App Subtrees / Agent Docs & DX /
  CI & Testing).
- Issue tracker: https://github.com/brianfiszman/patient-registration-stack-submission/issues

| Issue | Priority | Area | Summary |
|---|---|---|---|
| [#1](https://github.com/brianfiszman/patient-registration-stack-submission/issues/1) | P1 | Observability | Add `make obs-verify` read-only live smoke check |
| [#2](https://github.com/brianfiszman/patient-registration-stack-submission/issues/2) | P2 | CI & Testing | Add offline observability manifest and docs consistency check |
| [#3](https://github.com/brianfiszman/patient-registration-stack-submission/issues/3) | P2 | Observability | Execute dashboard and PromQL guide expressions as a live contract test |
| [#4](https://github.com/brianfiszman/patient-registration-stack-submission/issues/4) | P2 | Observability | Add Tempo metrics-generator visibility and observability pipeline alerts |
| [#5](https://github.com/brianfiszman/patient-registration-stack-submission/issues/5) | P3 | Observability | Track Tempo 2.9.0 `/status/ring` panic and cold-start readiness regression |
| [#6](https://github.com/brianfiszman/patient-registration-stack-submission/issues/6) | P2 | Dev Environment | Make `make obs-urls` resilient to individual port-forward restarts |
| [#7](https://github.com/brianfiszman/patient-registration-stack-submission/issues/7) | P2 | CI & Testing | Add GitHub Actions CI for quality gates and offline observability checks |
| [#8](https://github.com/brianfiszman/patient-registration-stack-submission/issues/8) | P1 | App Subtrees | Sync vendored backend/frontend subtrees with upstream main |

## Historical milestones (all Done)

- **Project #7 — Patient Registration: Kubernetes Dev Environment**
  https://github.com/users/brianfiszman/projects/7
  kind cluster, Helm chart, Tilt hot reload, migration Job, PVC persistence,
  Make targets and verification.
- **Project #8 — Patient Registration: Observability**
  https://github.com/users/brianfiszman/projects/8
  Prometheus/Grafana, alerts, postgres-exporter, Laravel `/metrics`, Loki/Alloy,
  OTel Collector/Tempo, runbook/clean-checkout verification, operational
  dashboards + PromQL guide, Tempo metrics-generator fix.

## How to add backlog work

1. Create a GitHub issue with **Problem**, **Evidence** and **Acceptance
   criteria** (English; labels where useful).
2. Add it to Project #9 with `Priority` and `Area`; reference related commits or
   docs in the body.
3. Update the table above and `docs/agent-context.md` if the change affects
   current state/known issues.
4. When completed, close the issue, ensure docs/wiki/memory are updated and
   keep the project status `Done`.
