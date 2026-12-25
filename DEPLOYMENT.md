# Deployment

One System runs as one Docker container with nginx, PHP, the queue worker and
the scheduler. The PostgreSQL database runs outside of it.

You need:

- a Linux server with Docker and its Compose plugin,
- a PostgreSQL database and a user that owns it,
- a domain name that points to the server. Without HTTPS, passwords and sign-in
  tokens can be read on the way.

## 1. Settings

```bash
git clone https://github.com/InSol-2021/one-system.git
cd one-system
cp .env.example .env
chmod 600 .env
```

`.env.example` explains the settings. Put values that contain a blank, `#` or
`$` in single quotes. Fill in at least these in `.env`:

| Setting | Value |
|---|---|
| `APP_URL` | The public address, for example `https://sso.example.com` |
| `APP_KEY` | Output of `echo "base64:$(openssl rand -base64 32)"` |
| `JWT_SECRET` | Output of `openssl rand -hex 48` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The database. For one on the same server: `DB_HOST=host.docker.internal` |
| `DB_SSLMODE` | If the database is on another server: `verify-full`, see below, or at least `require` |
| `FORCE_HTTPS` | `true`. Browsers are redirected to HTTPS; client systems that still call `http://` are refused |
| `MAIL_*` | Without mail, nobody can reset a password or change an email address |

Keep a copy of `APP_KEY` in a safe place, but not with the backups. Without it,
nobody can read the two-factor secrets in the database.

**Encrypted connection to the database.** With `DB_SSLMODE=require` nobody can
read along, but One System does not notice if another computer answers in place
of the database. `verify-full` does. It needs the certificate of the authority
(CA) that signed the certificate of the database server: save it as
`docker/certs/ca.crt` and set `DB_SSL_ROOT_CERT=/certs/ca.crt`. If it is a
well-known authority, `DB_SSL_ROOT_CERT=system` does without the file.

## 2. Start

**With HTTPS included.** Set `DOMAIN=sso.example.com` in `.env`. The domain needs
an IPv4 address (A record) that leads to this server, and no IPv6 address (AAAA
record). Ports 80 and 443 have to be free and reachable from the internet; the
certificate is requested and renewed automatically:

```bash
docker compose -f docker-production.yml --profile https up -d --build
```

**Behind your own proxy on this server.** One System then listens only on
`127.0.0.1:8000`:

```bash
docker compose -f docker-production.yml up -d --build
```

The proxy has to say who sent a request, and that it came over HTTPS. In nginx:

```nginx
location / {
    proxy_pass http://127.0.0.1:8000;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto $scheme;
}
```

Leave `TRUSTED_PROXIES` empty: One System then believes only programs on this
server.

**Behind a proxy on another computer.** Start One System with the same command,
but set two values in `.env` first:

- `HTTP_BIND`: an address of this server that only the proxy can reach, for
  example `10.0.0.5:8000`. Docker opens this port even if a firewall such as
  `ufw` closes it.
- `TRUSTED_PROXIES`: the address of the proxy. Never `*` or a whole network:
  everybody named here can pretend to have another address, and so avoid the
  sign-in limits and the IP whitelist.

The container updates the database tables every time it starts.

## 3. First administrator

```bash
docker compose -f docker-production.yml exec -u www one-system php artisan db:seed --force
```

This creates the account `admin` and prints its random password once. Sign in,
set your own email address and password, and switch on two-factor
authentication. The command does nothing if there already is an administrator.

## 4. Check

```bash
docker compose -f docker-production.yml exec -u www one-system php artisan cas:security-check
```

The command changes nothing. Fix every `FAIL`, and read every `WARN`.

## Backups

`scripts/backup-database.sh` writes an encrypted copy of the database. The
server only knows the public key, so nobody can read the backups with what is on
the server. It needs `pg_dump` and [`age`](https://github.com/FiloSottile/age)
on the server.

Create the key pair once, on another computer, and keep the file there:

```bash
age-keygen -o one-system-backup.key
```

Then add a line to the crontab of a user who can read `.env`:

```
15 2 * * * BACKUP_PUBLIC_KEY=age1... /path/to/one-system/scripts/backup-database.sh /var/backups/one-system
```

The script reads `DB_*` from `.env`. Two values there are only right inside the
container. If you use them, put the right ones for the server in front of the
command in that line: `DB_HOST=127.0.0.1` instead of `host.docker.internal`, and
`DB_SSL_ROOT_CERT=/path/to/one-system/docker/certs/ca.crt` instead of
`/certs/ca.crt`.

Backups are deleted after 14 days (`BACKUP_KEEP_DAYS`). Copy them to another
place as well. Test a restore from time to time; the head of the script shows
the command.

## Monitoring

| Address | Answers `200` if |
|---|---|
| `/health` | the application runs. Docker checks this itself |
| `/health/database` | the application reaches its database |

Let a monitoring service watch `/health/database`: without the database nobody
can sign in, although `/health` still answers.

```bash
docker compose -f docker-production.yml logs -f one-system
```

shows the requests, without tokens. The application's own log is in
`storage/logs` inside the container. The log of the included HTTPS proxy
(`logs https`) names complete addresses while One System does not answer, also
those of password reset links. Do not pass it on.

## Updates

Read the changelog at `/docs/changelog` first, and make a backup.

```bash
git pull
docker tag one-system-cas:latest one-system-cas:previous
docker compose -f docker-production.yml up -d --build
docker compose -f docker-production.yml exec -u www one-system php artisan cas:security-check
```

Add `--profile https` as in step 2 if you use it.

**From a version before 2.2.0:**

1. Read the upgrade notes in the changelog. Some settings have to be right before
   the first start, for example `TRUSTED_PROXIES`.
2. Stop the old containers with the file they were started with, for example
   `docker compose -f docker-compose.yml down`. Never add `-v`: that deletes the
   volumes.
3. Compare your `.env` with `.env.example`, and start as in step 2 above.
4. Run `php artisan cas:remove-old-secrets` the same way as the security check.
   It tells what earlier versions left in the database, for example passwords for
   client systems, and asks before it removes anything. Do this last: until then
   you can still go back to the version you had. Afterwards that version cannot
   read the password of the mail server any more.

## Sample applications

The eleven samples in [`examples/`](examples) show each SDK at work. They have
publicly known logins, so use them only for demonstrations, and not beside a
One System that people really use: they share its network, and it believes what
programs there say about the sender of a request. Give them another host name than
One System, because browsers send cookies to every port of the same host.

```bash
cd examples
cp .env.example .env
```

In `examples/.env`, set `CAS_PUBLIC_URL`, `SAMPLE_BASE_HOST`, and for each
sample a `…_CAS_SECRET` of its own (`openssl rand -hex 32`). Browsers and the
samples' containers both have to reach `CAS_PUBLIC_URL`. If the containers cannot,
add `CAS_INTERNAL_URL=http://one-system-cas`; that works only without
`FORCE_HTTPS=true`. Then register the samples at One System, and start them:

```bash
docker exec -u www --env-file .env one-system-cas php artisan db:seed --class='Database\Seeders\SampleClientsSeeder' --force
docker compose up -d --build
```

They run on ports 9101 to 9111. The images install the SDKs from the public
registries, not from `packages/`.

## Problems

| Problem | Reason |
|---|---|
| The container stops at once | `APP_KEY` or `JWT_SECRET` is missing. The log says which |
| The log repeats "Next attempt in 5 seconds" | The database does not answer. The reason follows in the same line |
| `root certificate file … does not exist` | `DB_SSLMODE=verify-full` needs `DB_SSL_ROOT_CERT`, see step 1 |
| Too many redirects | The proxy does not send `X-Forwarded-Proto`, or it runs on another computer and is not named in `TRUSTED_PROXIES` |
| The audit log shows the same address for everybody | The same with `X-Forwarded-For`. All visitors then share one sign-in limit |
| Signing in leads back to the sign-in page | `SESSION_SECURE_COOKIE=true`, but the page was opened without HTTPS |
| A client gets `403 Access denied` | The IP whitelist has active entries, and the client's server is not one of them |
| A client gets `401 Invalid client credentials` | Its client ID or secret is wrong, or the client system is switched off |
| `network one-system-network not found` | Start One System before the samples |
