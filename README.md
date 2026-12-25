# One System

Single sign-on for your applications (a Central Authentication Service). People
sign in once at One System. It then sends them to each connected application
with a token that works only once.

- **Admin panel:** users, client systems, IP whitelist, audit log, security settings
- **User portal:** connected systems, profile, two-factor authentication
- **SDKs** for eleven platforms in [`packages/`](packages), each with a sample
  application in [`examples/`](examples)
- **Documentation** for developers and administrators at `/docs` on every server

## How a sign-in works

1. The application sends the browser to `/sso/login?client_id=…`.
2. One System asks for the password and, if the user has switched it on, a
   two-factor code. Whoever is already signed in skips this step.
3. The browser returns to the callback URL that is registered for the
   application, with `?token=…`.
4. The application's **server** redeems the token at `/api/validate-token` with
   its client ID and client secret, receives the user, and starts its own session.

## Folders

| Folder | Content |
|---|---|
| `app/`, `resources/`, `routes/`, `database/` | The server: Laravel 12, Livewire 3, Tailwind CSS, PostgreSQL |
| `packages/` | The SDKs |
| `examples/` | One sample application per SDK |
| `Dockerfile`, `docker-production.yml` | The production image, see [DEPLOYMENT.md](DEPLOYMENT.md) |
| `docker-compose.yml`, `deploy.sh`, `deploy-docker.sh` | Development with Docker |
| `scripts/` | Encrypted database backup, SDK downloads |
| `tests/` | Tests of the server |

## Run it on your computer

You need PHP 8.3 or later with `pdo_pgsql`, Composer, Node.js 20 or later, and
PostgreSQL.

```bash
createdb one_system
cp .env.example .env
```

In `.env`, set:

```ini
APP_ENV=local
APP_DEBUG=true
SESSION_SECURE_COOKIE=false
DB_USERNAME=...
DB_PASSWORD=...
JWT_SECRET=...        # openssl rand -hex 48
```

Then:

```bash
composer install
npm ci && npm run build
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Open http://localhost:8000 and sign in as `admin`. The seeder prints the
password once; it never changes existing accounts.

With Docker instead of PHP and Node.js, run `./deploy-docker.sh`. The server is
then at http://localhost:96. PostgreSQL still runs outside of Docker
(`DB_HOST=host.docker.internal`).

## Tests

```bash
createdb one_system_test
php artisan test
```

The tests in `tests/Feature/Security` need this PostgreSQL database. They
rebuild it, so its name has to end in `_test`. `TEST_DB_HOST`, `TEST_DB_PORT`,
`TEST_DB_DATABASE`, `TEST_DB_USERNAME` and `TEST_DB_PASSWORD` point to another
one.

Each SDK has its own tests. `.github/workflows/tests.yml` runs all of them on
GitHub and shows the commands.

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan cas:security-check` | Reports unsafe settings and data. Changes nothing |
| `php artisan cas:remove-old-secrets` | Removes secrets that earlier versions stored. Asks first |
| `php artisan cas:regenerate-secrets` | A new secret for a client system |
| `php artisan cas:check-user`, `cas:unlock-user` | Look up an account, end a lock |
| `php artisan cas:sign-out-everyone` | Ends all sessions and "Remember me", for example after a break-in. Asks first |
| `php artisan cas:health-check`, `cas:db-status` | State of the application and the database |
| `php artisan model:prune` | Deletes expired tokens and log entries, if time limits are set. Runs every night |

`php artisan list cas` shows all of them.
