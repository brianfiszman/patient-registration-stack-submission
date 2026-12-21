# Patient Registration Backend

Laravel API for the Patient Registration fullstack challenge.

## Requirements

- Docker with Compose.

## Quickstart

```bash
cp .env.example .env
make up
make migrate
docker compose run --rm app php artisan storage:link
```

The API runs at `http://localhost:8000` and PostgreSQL is published on port `5434`.

## Useful commands

```bash
make test       # Run the test suite
make lint       # Check code style
make check      # Style, tests, and security audit
make fresh      # Recreate the schema and seed data
make logs       # Follow application and worker logs
```

You can also run Artisan and Composer commands inside Docker:

```bash
docker compose run --rm app php artisan about
docker compose run --rm app composer check
```

## Asynchronous email

Confirmation emails use Laravel's `log` mail driver. The worker writes sent
messages to `storage/logs/laravel.log`, so no external email service is required.

## API

The frontend is a separate React application and connects to this API through
`FRONTEND_URL` CORS configuration.

### Register a patient

`POST /api/patients` accepts multipart form data:

- `full_name`: letters and spaces only.
- `email`: a valid `@gmail.com` address.
- `country_code`: for example `+598`.
- `phone_number`: 6 to 15 digits.
- `document_photo`: a JPG image up to 5 MB.

```bash
curl -H 'Accept: application/json' \
  -F 'full_name=Ada Lovelace' \
  -F 'email=ada@gmail.com' \
  -F 'country_code=+598' \
  -F 'phone_number=99123456' \
  -F 'document_photo=@tests/Fixtures/document.jpg;type=image/jpeg' \
  http://localhost:8000/api/patients
```

Successful requests return `201`:

```json
{
  "data": {
    "id": 1,
    "full_name": "Ada Lovelace",
    "email": "ada@gmail.com",
    "country_code": "+598",
    "phone_number": "99123456",
    "document_photo_url": "http://localhost:8000/storage/patients/example.jpg"
  }
}
```

Validation failures return `422` with messages keyed by field.

### List patients

`GET /api/patients` returns patients newest first:

```bash
curl -H 'Accept: application/json' http://localhost:8000/api/patients
```

```json
{
  "data": []
}
```
