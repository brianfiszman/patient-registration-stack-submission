# Patient Registration Frontend

React client for the Patient Registration fullstack challenge.

## Stack

- React 19 and TypeScript
- Vite
- Vitest and Testing Library
- Oxlint and Prettier
- CSS Modules, without component UI libraries

## Local development

```bash
cp .env.example .env
npm install
npm run dev
```

The app runs at `http://localhost:5173` and expects the backend at
`http://localhost:8000`. Change `VITE_API_URL` if the API runs elsewhere.

## Docker

```bash
cp .env.example .env
docker compose up --build
```

The development container mounts the source directory and runs Vite on port
`5173`.

To build the production image:

```bash
docker build --target production -t patient-registration-frontend .
```

## Quality commands

```bash
npm run typecheck
npm run lint
npm run test
npm run build
npm run check
```

`npm run check` runs type checking, lint, tests, and the production build.

## Features

- Expandable patient cards with document photos.
- Loading, empty, error, and populated list states.
- `Add Patient` form with client-side validation.
- Separate country code and phone number fields.
- JPG-only drag-and-drop upload.
- Field errors displayed after submit.
- Animated success and error modal.
- Automatic list refresh after registration.

## Backend

The API repository is
[`patient-registration-backend`](https://github.com/brianfiszman/patient-registration-backend).
