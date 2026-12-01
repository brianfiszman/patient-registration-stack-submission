# Patient Registration API

Laravel API for registering patients and sending asynchronous confirmation emails.

## Requirements

- Docker with Compose.

## Run locally

```bash
cp .env.example .env
make up
make migrate
docker compose run --rm app php artisan storage:link
```

The API runs at `http://localhost:8000`. PostgreSQL is published on port `5434`.

## Endpoints

### Register a patient

`POST /api/patients` accepts multipart form data:

- `full_name`
- `email` (`@gmail.com`)
- `country_code`
- `phone_number`
- `document_photo` (JPG, up to 5 MB)

```bash
curl -H 'Accept: application/json' \
  -F 'full_name=Ada Lovelace' \
  -F 'email=ada@gmail.com' \
  -F 'country_code=+598' \
  -F 'phone_number=99123456' \
  -F 'document_photo=@tests/Fixtures/document.jpg;type=image/jpeg' \
  http://localhost:8000/api/patients
```

### List patients

`GET /api/patients` returns patients newest first.

## Email

Confirmation emails are queued and handled by the worker. The log mail driver
writes them to `storage/logs/laravel.log`.

## Tests

```bash
make check
```
