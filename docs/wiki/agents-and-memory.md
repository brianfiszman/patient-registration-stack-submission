# Agents & Memory

[Home](README.md)

This repository treats agent guidance, memory and skills as versioned project
assets so context is not lost in chat sessions.

## Entry points

| File | Purpose |
|---|---|
| [AGENTS.md](../../AGENTS.md) | Root rules: start here, source of truth, commands, workflow, conventions |
| [observability/AGENTS.md](../../observability/AGENTS.md) | Rules for `observability/`: single writer, manifest registration, live validation, hardening/budget, docs updates |
| [docs/agent-context.md](../agent-context.md) | Durable project memory: current verified state, commit timeline, decisions, incidents/lessons, known issues, validation baseline, backlog link |
| [README.md](../../README.md) | Human quickstart and links |

For app-only work, also load the standalone repo guidance:
`patient-registration-backend/AGENTS.md` + its skill and
`patient-registration-frontend/AGENTS.md` + its skill. Changes under
`backend/`/`frontend/` belong upstream and arrive via `make sync`.

## Skills (`.opencode/skills/`)

| Skill | Load when |
|---|---|
| [patient-registration-stack](../../.opencode/skills/patient-registration-stack/SKILL.md) | Any stack change: Makefile, Compose, Tilt, Helm, docs, verification, coordination |
| [observability-stack](../../.opencode/skills/observability-stack/SKILL.md) | Operating/changing observability: `make obs-*`, Helm values, Grafana/Tempo/Loki/OTel ops, hardening, clean checkout |
| [observability-dashboards](../../.opencode/skills/observability-dashboards/SKILL.md) | Grafana dashboard ConfigMaps, panels, PromQL/TraceQL queries, Drilldown, `docs/promql-queries.md` |
| [observability-verification](../../.opencode/skills/observability-verification/SKILL.md) | Live read-only validation, PASS/FAIL evidence, smoke checks, memory budget, release safety |

## Working agreement

1. **Scope + ownership first.** In parallel work, assign each file to one
   writer. Author edits; validator stays read-only against the live cluster;
   release gate reviews the diff, checks docs/artifacts and pushes.
2. **Stay in the local kind context** (`kind-patient-registration`); preserve
   observability hardening and the < 2 GB memory budget.
3. **Validate live**, not just by reading code. Use
   [Health & verification](health-and-verification.md) and the verification
   skill; report handoffs concisely (commit hash, files, evidence, pending).
4. **Keep context lean.** Grep targeted sections/diffs instead of re-reading the
   ~35 KB `docs/observability.md` or ~24 KB `docs/promql-queries.md`.
5. **Clean up and record.** Remove temporary jobs/namespaces/port-forwards;
   leave intentional long-running shells owned/documented. Update
   `docs/agent-context.md`, relevant skills/AGENTS and this wiki after
   milestones/incidents; file follow-ups in [Backlog & projects](backlog-and-projects.md).
6. **English only** in code/docs/issues/commits; never commit `.env`, secrets or
   generated artifacts.

## Memory maintenance checklist

After a milestone, incident or architectural decision:

- [ ] Update the affected wiki page (and `[Home](README.md)` navigation if adding one).
- [ ] Update `docs/agent-context.md` with dated state/decision/lesson/known issue.
- [ ] Update the matching skill under `.opencode/skills/` if the lesson changes
      how agents should work; update AGENTS.md only for durable rules.
- [ ] Add or close GitHub issues in Project #9 and sync the table in
      [Backlog & projects](backlog-and-projects.md).
- [ ] Run a relative-link check, `git diff --check`, verify no secrets and commit
      in English.
