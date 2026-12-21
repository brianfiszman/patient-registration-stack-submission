# AGENTS

Guidance for agents working in the Patient Registration stack.

## Required skill

Load `.opencode/skills/patient-registration-stack/SKILL.md` before changing the
stack, subtrees, Compose, Makefile, or environment configuration.

## Source of truth

- Application changes belong in the standalone backend and frontend repositories.
- This repository vendors both codebases with Git subtree.
- Synchronize with `make sync` and commit the updated subtrees.

## Commands

```bash
make install
make check
make logs
make sync
```

## Conventions

- Keep all code and documentation in English.
- Do not commit `.env`, vendor directories, node_modules, logs, or uploaded files.
- Keep the root Compose file aligned with the service names used by the Makefile.
- Verify stack changes from a clean checkout before merging.
