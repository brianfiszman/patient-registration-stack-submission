# AGENTS

Guidance for agents working in the Patient Registration stack.

## Start here

1. Load `.opencode/skills/patient-registration-stack/SKILL.md` before changing
   the stack, subtrees, Compose, Makefile, or environment configuration.
2. Read `docs/agent-context.md` for the durable project memory: current state,
   decisions, known issues, incidents and backlog links. For human navigation
   and all URLs/dashboards, start at the
   [GitHub Wiki](https://github.com/brianfiszman/patient-registration-stack-submission/wiki).
3. Load the matching domain skill before touching that area:
   - `observability-stack` — `make obs-*`, Helm values, Grafana/Tempo/Loki/OTel
     ops, hardening, clean-checkout verification.
   - `observability-dashboards` — dashboard ConfigMaps, panels, PromQL guides,
     TraceQL/Drilldown queries.
   - `observability-verification` — live cluster validation, PASS/FAIL evidence,
     smoke checks and memory budget checks.
   - For `observability/` edits also read `observability/AGENTS.md`.
4. For application code, work in the standalone repos and load their
   `AGENTS.md`/skills (`patient-registration-backend`, `patient-registration-frontend`).
   Changes under `backend/` and `frontend/` arrive via Git subtree.

## Source of truth

- Application changes belong in the standalone backend and frontend repositories.
- This repository vendors both codebases with Git subtree.
- Synchronize with `make sync` and commit the updated subtrees. Do not
  squash-merge PRs that establish or update subtrees.
- Stack infrastructure, observability, docs, skills and agent memory belong here.
- Keep running project state, decisions and incident lessons in
  `docs/agent-context.md`; update it at the end of a milestone or incident.

## Commands

```bash
make install          # Docker Compose: build/start, migrate, storage-link
make check            # backend + frontend quality checks (Docker Compose)
make logs
make sync             # pull both app subtrees from upstream main

make dev-up           # kind + Tilt Kubernetes dev environment (hot reload)
make dev-status / dev-health / dev-logs SERVICE=backend
make dev-down         # stop workloads, keep PVC data
make dev-destroy      # remove app namespace and persistent data

make obs-up           # install/upgrade opt-in observability stack
make obs-status
make obs-urls         # port-forward Grafana :3000, Prometheus :9090, Tempo :3200
make obs-down         # remove observability namespace only; app data untouched
```

## Workflow

- Track follow-ups in GitHub Project **Patient Registration: Stack Backlog**
  (https://github.com/users/brianfiszman/projects/9). Create issues with
  problem, evidence, acceptance criteria and Area/Priority labels; reference
  them in commits/PRs. Do not leave known issues only in chat.
- Parallel agents: agree on scope and file ownership first. Use a single writer
  per file/repo change, a read-only validator for live evidence, and a release
  gate to review the diff and push. Report handoffs concisely with commit hash,
  files, evidence and pending items.
- Validate changes against the live kind cluster when applicable, and verify
  stack changes from a clean checkout before merging.
- Clean up temporary resources (test Jobs, temporary namespaces/pods,
  port-forwards) and never leave unowned background shells. When stopping a
  long-running environment is not desired, record who owns it and how to stop it.
- Do not commit `.env`, vendor, node_modules, logs, uploads, rendered manifests
  or other generated artifacts.

## Conventions

- Keep all code, documentation, comments, issues and commit messages in English.
- Do not weaken observability hardening or resource limits (Grafana sidecar
  timeouts/health ports/resources, memory budget <= 2 GB) without evidence.
- Prefer targeted `grep`/`sed`/diff reads over re-reading large docs; keep
  `docs/agent-context.md`, skills and runbooks current when behavior or
  environment facts change.
- Preserve the root Compose file aligned with the service names used by the
  Makefile, and keep Tilt/Helm/Makefile/README aligned for Kubernetes changes.
