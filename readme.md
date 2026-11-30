## Dependancies

- docker
- docker compose
- make

## Use

```shell
make install
```

You now car run https://project.app.local


To change project.app.local to whatever.app.local, change nginx network alias in compose.yaml

## Database

PostgreSQL runs in the `db` service. After the first `make up`:

```shell
make db-create
make migrate
```

## Authentication (JWT)

```shell
make jwt-keys   # generates config/jwt/*.pem (git-ignored)
```

| Endpoint | Description |
| --- | --- |
| `POST /api/users` | Public registration (`email`, `plainPassword` ≥ 12 chars) |
| `POST /auth/login` | `{"email", "password"}` → `{"token", "refresh_token"}` |
| `POST /auth/refresh` | `{"refresh_token"}` → new `token` and `refresh_token` (single use) |
| `/api/*` | Requires `Authorization: Bearer <token>` |

The JWT lasts 15 minutes, the refresh token 30 days.
In production, override `JWT_PASSPHRASE` (and `APP_SECRET`) with real secrets: the values in `.env` are for development only.

## Tests

```shell
make test-db
make test
```
