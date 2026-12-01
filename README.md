# Patient Registration Stack

Self-contained Docker Compose stack for the Patient Registration application.

## Run

```bash
cp .env.example .env
make install
```

- Frontend: http://localhost:5173
- API: http://localhost:8000
- PostgreSQL: localhost:5434

## Commands

```bash
make up
make down
make reset
make migrate
make check
make logs
```

Confirmation emails are written to `backend/storage/logs/laravel.log` by the
queue worker.
