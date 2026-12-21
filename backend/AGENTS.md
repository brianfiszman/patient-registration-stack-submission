# AGENTS

Guidance for agents working in this repository.

## Required skill

Load `.opencode/skills/patient-registration-backend/SKILL.md` before backend work. It records the challenge scope, verified Docker workflow, ports, storage requirements, queue, email, and validation contract.

## Rule zero: Docker

PHP, Composer, and PostgreSQL run in Docker. Do not install them on the host.

```bash
make up
make migrate
make test
make check
docker compose run --rm app php artisan <command>
```

## Workflow

1. Work from the GitHub issue that covers the change.
2. Use a branch named `<type>/<issue>-<slug>`.
3. Add or update tests for behavior changes.
4. Keep controllers thin and validation in FormRequests.
5. Run `make check` before opening a PR.
6. Close the issue with `Closes #N` in the PR description.

## Conventions

- All code, comments, documentation, tests, and human-readable strings are in English.
- Use `declare(strict_types=1)` in every project-owned PHP file.
- Call `env()` only in `config/`.
- Use explicit `$fillable` properties on models.
- Reject unknown request fields.
- Keep the implementation limited to the Patient Registration challenge.
- Use PostgreSQL host port `5434`; the source boilerplate already uses `5433`.
- Keep the Laravel storage skeleton present. Missing cache/view directories make `/up` fail with `Please provide a valid cache path`.

## Testing

- `tests/Unit`: pure logic without a database.
- `tests/Feature`: HTTP endpoints with PostgreSQL and `RefreshDatabase`.
- Fake external services such as mail, queues, and storage in tests.
