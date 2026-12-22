# Patient Registration Stack — Repo Wiki

Welcome to the **in-repo wiki** for the Patient Registration stack. All pages
are versioned Markdown under `docs/wiki/` and reviewed like code — there is no
separate GitHub Wiki to drift out of date.

Start here if you are new to the repo, looking for a running service URL, or
trying to remember how to validate, operate or extend the stack.

## Navigation

| Page | What it answers |
|---|---|
| [Quick links](quick-links.md) | All local URLs, Grafana dashboard links, Prometheus/Tempo endpoints, GitHub repo/projects/issues, docs and skills |
| [Architecture overview](architecture.md) | How the app, Compose, kind/Tilt and observability fit together; repo layout and flow of requests/traces/logs |
| [Grafana & PromQL](grafana-and-promql.md) | Dashboard catalog, datasources, Grafana Explore/Drilldown, PromQL guide and dashboard editing conventions |
| [Health & verification](health-and-verification.md) | Healthy baseline, live health checks, PASS/FAIL verification workflow, release safety checks |
| [Operations & troubleshooting](operations-and-troubleshooting.md) | Environment lifecycle commands, long-running shells, known issues and symptom→fix table |
| [Agents & memory](agents-and-memory.md) | Skills, AGENTS.md files, project memory, single-writer/validator/release-gate workflow |
| [Backlog & projects](backlog-and-projects.md) | GitHub Project #9 backlog, open issues and historical milestones |

## Source-of-truth documents

The wiki summarizes and links; detailed reference docs remain authoritative:

- [README](../../README.md) — quickstart and commands
- [docs/observability.md](../observability.md) — observability architecture, runbook, verification evidence, limitations
- [docs/promql-queries.md](../promql-queries.md) — prebuilt PromQL query guide
- [docs/kubernetes-dev.md](../kubernetes-dev.md) — Kubernetes/Tilt development environment
- [docs/agent-context.md](../agent-context.md) — durable agent memory: current state, decisions, incidents, known issues
- [AGENTS.md](../../AGENTS.md) and [observability/AGENTS.md](../../observability/AGENTS.md) — agent rules
- Skills under [`.opencode/skills/`](../../.opencode/skills/) — `patient-registration-stack`, `observability-stack`, `observability-dashboards`, `observability-verification`

## Wiki maintenance rules

- Keep wiki pages in **English**, concise and navigational; link to the
  authoritative doc/skill instead of duplicating long procedures.
- Update the relevant wiki page (and `docs/agent-context.md` when state/decisions
  change) after milestones, incidents or new tooling.
- Use relative Markdown links only (no absolute workspace paths); keep `[Home]`
  navigation and the table above in sync when adding pages.
- Never commit `.env`, passwords, tokens, kubeconfig or other secrets. Refer to
  `.env` variable names only.
- Single writer per page while multiple agents work; run a link check and
  `git diff --check` before committing.
