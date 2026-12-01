# Patient Registration Frontend

React client for registering and viewing patients.

## Requirements

- Node.js 22 or Docker.

## Run locally

```bash
cp .env.example .env
npm install
npm run dev
```

The app runs at `http://localhost:5173` and expects the API at
`http://localhost:8000`.

## Run with Docker

```bash
cp .env.example .env
docker compose up --build
```

## Checks

```bash
npm run check
```

This runs type checking, lint, tests, and the production build.

## Features

- Expandable patient cards.
- Loading, empty, and error states.
- Registration form with validation.
- JPG drag-and-drop upload.
- Animated success and error modal.
- Automatic list refresh after registration.
