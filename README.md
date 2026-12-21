# Patient Registration Stack

Self-contained Docker Compose stack for the Patient Registration challenge.

The application code is imported from two standalone repositories with Git
subtree:

- `backend/`: Laravel API and queue worker.
- `frontend/`: React client.

## Requirements

- Docker with Compose.
- Git.

## Quickstart

```bash
git clone https://github.com/brianfiszman/patient-registration-stack.git
cd patient-registration-stack
cp .env.example .env
make install
```

Services:

| Service | URL |
|---|---|
| Frontend | http://localhost:5173 |
| Backend API | http://localhost:8000 |
| PostgreSQL | localhost:5434 |

Confirmation emails use Laravel's `log` mail driver and are written to
`backend/storage/logs/laravel.log` by the worker.

## Commands

```bash
make up             # Build and start all services
make down           # Stop services and keep data
make reset          # Stop services and delete the database volume
make migrate        # Run backend migrations
make storage-link   # Link public storage for document photos
make check          # Run backend and frontend quality gates
make logs           # Follow all service logs
make ps             # Show service status
```

## Synchronizing application code

This repository is the distribution and orchestration layer. Make application
changes in the standalone repositories first:

- https://github.com/brianfiszman/patient-registration-backend
- https://github.com/brianfiszman/patient-registration-frontend

Then pull the updated commits into this stack:

```bash
make sync
```

Or update one side:

```bash
make sync-backend
make sync-frontend
```

Commit the resulting subtree changes in this repository.

Do not squash-merge PRs that establish or update subtrees. Use a merge commit or
fast-forward merge so `git subtree` keeps the history metadata it needs to detect
the current upstream commit.

## Standalone repositories

Each subtree keeps its own README, tests, Dockerfile, and project skill. The
root Compose file is the source of truth for running the complete stack.
