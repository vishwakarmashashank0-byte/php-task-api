# PHP Task API

An advanced-level **learning project** — I am currently learning backend development, so this is honest practice code, not a production service. Tasks are stored in a temporary JSON file for learning and may reset.

## Features

- JWT auth concept: `POST /api/auth/login` issues an HS256 token; writes require `Authorization: Bearer <token>`
- Validation: title 3–100 chars, `done` boolean, `priority` in `low|medium|high` (422 with details)
- Pagination & search: `GET /api/tasks?q=learn&page=1&limit=5&done=false`
- Consistent error handling: `{ "error": { "code", "message", "details" } }`
- Frontend UI in [`frontend/index.html`](frontend/index.html): login, search, pagination, add/delete
- Tests in [`tests/test_api.php`](tests/test_api.php)

## Architecture

```
frontend/index.html --fetch + Bearer JWT--> index.php (PHP built-in server)
                                              |- signJwt / verifyJwt (hash_hmac)
                                              |- validateTask()
                                              |- temp JSON task store (MySQL/PDO later)
```

## Run

```bash
php -S localhost:8001 index.php
# http://localhost:8001/health
```

Demo login: `demo@example.com` / `demo1234`. Set `JWT_SECRET` via environment in real deployments.

## API

| Method | Path | Auth |
|---|---|---|
| GET | `/health` | No |
| POST | `/api/auth/login` | No |
| GET | `/api/tasks?q=&page=&limit=&done=` | No |
| GET | `/api/tasks/{id}` | No |
| POST | `/api/tasks` | Yes |
| PUT | `/api/tasks/{id}` | Yes |
| DELETE | `/api/tasks/{id}` | Yes |

## Tests

```bash
php tests/test_api.php
```

## Learning next

- Laravel/Slim, PDO with MySQL, `password_hash` for users
- Refresh tokens, rate limiting, deployment with HTTPS

Part of my [backend-learning-projects](https://github.com/vishwakarmashashank0-byte/backend-learning-projects) series.
